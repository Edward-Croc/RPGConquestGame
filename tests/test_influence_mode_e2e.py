"""Playwright E2E tests for claimMode 'influence' (zone control by presence).

At each end of turn, the most influential faction takes a zone when it reaches
influenceMinimum (3) and beats the holder by claimDiff (1). No agent claims.

All assertions are UI-only, so the file runs under UI_ONLY=1. Holder and banner
are read on the admin zone table.

Setup (TestConfig, one load, two ends of turn). Agents are moved, then turn 0 ends :

  Zeta-Unclaimed      free. Charlie 2 agents                      -> 2, stays free
  Epsilon-Controlled  free. Delta 3 agents, Foxtrot 3 agents      -> tie, stays free
  Gamma-Claims        held by Alpha under its banner. Alpha 1 hidden agent = 1 + 1 + 1 = 3,
                      Beta 3 agents = 3                           -> tie, Alpha keeps it
  Delta-Disputed      free, banner Beta. Echo 3 agents, one hidden -> 2, stays free
  Alpha-Investigation free. Golf 3 agents, one captured by Alpha during the turn
                                                                  -> 2, stays free
  Theta-Artefacts     free. Foxtrot 2 agents + 1 base = 4, Echo 1 agent + 1 base = 3
                                                                  -> Foxtrot, no banner
  Eta-Hidden          held by Golf, nobody there                  -> Golf keeps it

Between the turns, Foxtrot changes the banner of Theta-Artefacts, and :

  Zeta-Unclaimed      Charlie sends a third agent                 -> 3, Charlie takes it
  Gamma-Claims        Beta sends a fourth agent                   -> 4 against 3, Beta takes it
  Delta-Disputed      a double agent of Golf and Echo is recruited -> Echo 3, takes it

Run:
    python3 -m pytest tests/test_influence_mode_e2e.py -v
"""
import re

import pytest

from conftest import PHP_BASE_URL, ensure_gm_login
from helpers import (
    DB_AVAILABLE, assert_no_collected_php_errors, clear_ui_caches, end_turn,
    load_minimal_data, load_scenario_via_admin, register_php_error_listener,
    safe_goto, set_config_via_ui, ui_all_zones, ui_attack, ui_controller_id,
    ui_hide_click, ui_move, ui_recruit_perfect_worker, ui_worker_id,
    worker_report_html,
)

ZONES_URL = f"{PHP_BASE_URL}/zones/action.php"
MOVES = {
    "Zeta-Unclaimed": ["Chain_C", "Inv_Atk_2"],
    "Epsilon-Controlled": ["Chain_D", "Inv_Def_2", "Claim_Def_2", "Chain_F", "Counter_Def", "Keep_Atk"],
    "Gamma-Claims": ["Chain_A", "Chain_B", "Even_Def", "Inv_Def_1"],
    "Delta-Disputed": ["Chain_E", "Claim_Atk_1", "Riposte_R3_B"],
    "Alpha-Investigation": ["Chain_G", "Counter_Atk", "Inv_Atk_1"],
}

_state = {}


def _as_controller(page, lastname):
    """Play as one faction."""
    controller_id = ui_controller_id(page, lastname, base_url=PHP_BASE_URL)
    safe_goto(page, f"{PHP_BASE_URL}/base/accueil.php?controller_id={controller_id}&chosir=Choisir")
    return controller_id


def _zone_boxes(page, lastname):
    """The zone page of a faction, as {zone name: text of its box}."""
    _as_controller(page, lastname)
    safe_goto(page, ZONES_URL)
    boxes = {}
    for box in page.locator("div.zones div.box[id^='zone-']").all():
        text = " ".join(box.text_content().split())
        boxes[text.split(" (")[0]] = text
    return boxes


def _influence(box_text):
    return int(re.search(r"Notre influence : (-?\d+)", box_text).group(1))


def _zones(page):
    return {zone["name"]: zone for zone in ui_all_zones(page, base_url=PHP_BASE_URL)}


def _give_zone(page, zone_name, holder):
    """Set a zone's holder from the admin page."""
    safe_goto(page, f"{PHP_BASE_URL}/zones/management_zones.php")
    row = page.locator(f"tr:has(td:text-is('{zone_name}'))")
    select = row.locator("select[name='holder_id']")
    select.select_option(select.locator("option", has_text=holder).first.get_attribute("value"))
    row.locator("button[type='submit']").click()
    page.wait_for_load_state("load")


def _post_banner(page, zone_id, banner):
    """A forged banner change, straight to the server."""
    response = page.request.post(ZONES_URL, form={
        "change_banner": "1", "zone_id": str(zone_id), "banner_controller_id": str(banner),
    })
    return response.status, response.text()


def _submit_banner(page, zone_id, banner):
    """The banner change a player makes on the zone page."""
    safe_goto(page, f"{ZONES_URL}#zone-{zone_id}")
    form = page.locator(f"#zone-{zone_id} form.zone-banner")
    if not form.is_visible():
        page.locator(f"#zone-{zone_id} h3").click()
    form.locator("select").select_option(str(banner))
    page.once("dialog", lambda dialog: dialog.accept())
    form.locator("input[name='change_banner']").click()
    page.wait_for_load_state("load")


@pytest.fixture(scope="module", autouse=True)
def influence_state(browser):
    """Play the two turns once, and snapshot the pages at each stage."""
    _state.clear()
    if DB_AVAILABLE:
        load_minimal_data()
    load_scenario_via_admin(browser, PHP_BASE_URL, "TestConfig")

    context = browser.new_context()
    page = context.new_page()
    register_php_error_listener(page)
    try:
        ensure_gm_login(page, PHP_BASE_URL)
        clear_ui_caches()
        set_config_via_ui(page, "claimMode", "influence", base_url=PHP_BASE_URL)

        _give_zone(page, "Eta-Hidden", "Golf")
        for zone_name, agents in MOVES.items():
            for lastname in agents:
                ui_move(page, lastname, zone_name, base_url=PHP_BASE_URL)
        ui_attack(page, "Inv_Atk_1", "Chain_G", base_url=PHP_BASE_URL)
        ui_hide_click(page, "Chain_A", base_url=PHP_BASE_URL)
        ui_hide_click(page, "Chain_E", base_url=PHP_BASE_URL)

        chain_b = ui_worker_id(page, "Chain_B", base_url=PHP_BASE_URL)
        _as_controller(page, "Beta")
        safe_goto(page, f"{PHP_BASE_URL}/workers/action.php?worker_id={chain_b}")
        _state["agent_page"] = page.content()
        safe_goto(page, f"{PHP_BASE_URL}/workers/viewAll.php")
        _state["agents_page"] = page.content()
        _state["forged_claim"] = page.request.get(
            f"{PHP_BASE_URL}/workers/action.php?worker_id={chain_b}&claim=1").status
        safe_goto(page, f"{PHP_BASE_URL}/base/systemPresentation.php")
        _state["guide"] = " ".join(page.locator("body").text_content().split())
        _state["alpha_before"] = _zone_boxes(page, "Alpha")
        _state["echo_before"] = _zone_boxes(page, "Echo")

        ensure_gm_login(page, PHP_BASE_URL)
        end_turn(page)
        _state["first"] = _zones(page)
        _state["golf_after"] = _zone_boxes(page, "Golf")
        _state["foxtrot_after"] = _zone_boxes(page, "Foxtrot")

        theta = _state["first"]["Theta-Artefacts"]["id"]
        gamma = _state["first"]["Gamma-Claims"]["id"]
        ids = {name: ui_controller_id(page, name, base_url=PHP_BASE_URL) for name in ("Delta", "Echo", "Foxtrot")}

        # Echo does not hold Theta, Foxtrot does.
        _as_controller(page, "Echo")
        _state["post_not_holder"] = _post_banner(page, theta, ids["Echo"])
        _state["banner_not_holder"] = _zones(page)["Theta-Artefacts"]["claimer_name"]
        _as_controller(page, "Foxtrot")
        _state["post_unknown"] = _post_banner(page, theta, 99999)
        _state["post_same"] = _post_banner(page, theta, "null")
        _submit_banner(page, theta, ids["Delta"])
        _state["banner_changed"] = _zones(page)["Theta-Artefacts"]["claimer_name"]
        _state["foxtrot_changed"] = _zone_boxes(page, "Foxtrot")
        _state["post_twice"] = _post_banner(page, theta, ids["Foxtrot"])
        _state["banner_twice"] = _zones(page)["Theta-Artefacts"]["claimer_name"]

        ui_move(page, "Claim_Atk_2", "Zeta-Unclaimed", base_url=PHP_BASE_URL)
        ui_move(page, "Claim_Def_1", "Gamma-Claims", base_url=PHP_BASE_URL)
        ui_recruit_perfect_worker(
            page, ui_controller_id(page, "Golf", base_url=PHP_BASE_URL), "Delta-Disputed",
            "Influence_Double", "Blank Slate", "Test_Job_GoTraitor_Echo", base_url=PHP_BASE_URL)
        _state["golf_double"] = _zone_boxes(page, "Golf")
        _state["echo_double"] = _zone_boxes(page, "Echo")

        ensure_gm_login(page, PHP_BASE_URL)
        end_turn(page)
        _state["second"] = _zones(page)
        _state["reports"] = {
            name: worker_report_html(page, name, base_url=PHP_BASE_URL)
            for name in ("Chain_A", "Chain_B", "Chain_C")
        }
        _as_controller(page, "Foxtrot")
        _submit_banner(page, theta, ids["Foxtrot"])
        _state["banner_next_turn"] = _zones(page)["Theta-Artefacts"]["claimer_name"]
        _as_controller(page, "Alpha")
        _state["post_lost_zone"] = _post_banner(page, gamma, "null")

        assert_no_collected_php_errors(page)
        yield
    finally:
        try:
            ensure_gm_login(page, PHP_BASE_URL)
            set_config_via_ui(page, "claimMode", "worker", base_url=PHP_BASE_URL)
        finally:
            context.close()


class TestTakingAZone:

    @pytest.mark.parametrize("zone,reason", [
        ("Zeta-Unclaimed", "2 is below the minimum of 3"),
        ("Epsilon-Controlled", "two factions tie at 3"),
        ("Delta-Disputed", "a hidden agent does not count to take a zone"),
        ("Alpha-Investigation", "an agent captured during the turn no longer counts"),
    ])
    def test_free_zone_stays_free(self, zone, reason):
        assert _state["first"][zone]["holder_name"] in ("", "Aucun", "None", "--"), (
            f"{reason}; got {_state['first'][zone]}"
        )

    def test_most_influential_faction_takes_a_free_zone(self):
        assert "Foxtrot" in _state["first"]["Theta-Artefacts"]["holder_name"]

    def test_tie_with_the_holder_changes_nothing(self):
        """Without the hidden agent, Alpha would defend at 2 and lose to Beta's 3."""
        assert "Alpha" in _state["first"]["Gamma-Claims"]["holder_name"]

    def test_minimum_reached(self):
        assert "Charlie" in _state["second"]["Zeta-Unclaimed"]["holder_name"]

    def test_one_more_than_the_holder(self):
        assert "Beta" in _state["second"]["Gamma-Claims"]["holder_name"]

    def test_double_agent_counts_for_both_masters(self):
        assert _influence(_state["golf_double"]["Delta-Disputed"]) == 1
        assert _influence(_state["echo_double"]["Delta-Disputed"]) == 3
        assert "Echo" in _state["second"]["Delta-Disputed"]["holder_name"]

    def test_absent_holder_keeps_its_zone(self):
        """Golf holds Eta-Hidden on both turns with no agent and no location there."""
        assert "Golf" in _state["first"]["Eta-Hidden"]["holder_name"]
        assert "Golf" in _state["second"]["Eta-Hidden"]["holder_name"]


class TestBanner:

    def test_taking_a_zone_leaves_the_banner(self):
        assert "Alpha" in _state["second"]["Gamma-Claims"]["claimer_name"], "Beta took the zone, not its banner"
        assert "Beta" in _state["second"]["Delta-Disputed"]["claimer_name"]

    def test_holder_changes_the_banner(self):
        assert "Delta" in _state["banner_changed"]

    def test_asking_for_the_same_banner_costs_nothing(self):
        assert _state["post_same"][0] == 200, "the banner in place is accepted, and the change after it worked"

    def test_second_change_of_the_turn_is_refused(self):
        status, body = _state["post_twice"]
        assert status == 403 and "déjà été changée" in body
        assert "Delta" in _state["banner_twice"]
        assert "La bannière a déjà été changée" in _state["foxtrot_changed"]["Theta-Artefacts"]
        assert "Lever la bannière" not in _state["foxtrot_changed"]["Theta-Artefacts"]

    def test_change_is_available_again_next_turn(self):
        assert "Foxtrot" in _state["banner_next_turn"]

    def test_only_the_holder_may_change_it(self):
        assert _state["post_not_holder"][0] == 403
        assert "Echo" not in _state["banner_not_holder"]
        assert _state["post_lost_zone"][0] == 403, "the former holder can no longer change it"

    def test_unknown_banner_is_refused(self):
        assert _state["post_unknown"][0] == 400


class TestWhatPlayersSee:

    def test_own_influence(self):
        """Alpha holds Gamma-Claims, Echo has two visible agents of three in Delta-Disputed."""
        assert _influence(_state["alpha_before"]["Gamma-Claims"]) == 3
        assert _influence(_state["echo_before"]["Delta-Disputed"]) == 2
        assert _influence(_state["echo_before"]["Theta-Artefacts"]) == 3

    def test_only_its_own_influence(self):
        """Foxtrot holds Theta with 5, Golf only reads the 2 of its own locations."""
        assert _influence(_state["foxtrot_after"]["Theta-Artefacts"]) == 5
        golf = _state["golf_after"]["Theta-Artefacts"]
        assert _influence(golf) == 2 and golf.count("influence") == 1
        assert "Lever la bannière" not in golf

    def test_claiming_is_gone(self):
        assert "Revendiquer" not in _state["agent_page"] and "Protéger" not in _state["agent_page"]
        assert "Surveiller" in _state["agent_page"], "the other actions are still offered"
        assert "Revendiquer" not in _state["agents_page"]
        assert _state["forged_claim"] == 403

    def test_no_report_tells_a_zone_was_taken(self):
        for lastname, html in _state["reports"].items():
            assert "Changements" in html, f"{lastname} should have a report"
            assert "Controle:" not in html, f"{lastname} should read nothing about the zone changing hands"

    def test_guide_explains_influence(self):
        assert "L'influence et le contrôle" in _state["guide"]
        assert "Un agent caché aide à garder" in _state["guide"]
        assert "La revendication d'un" not in _state["guide"]
