"""Playwright E2E tests for the three searches of the end of turn (issue #234).

Each search has its own action list in the configuration :
  investigateActionsList      the enemy agents of the zone
  locationSearchActionsList   the secret locations of the zone
  zoneHolderSearchActionsList the network holding the zone

By default an agent on defend_location runs the first and the third, never the
second. The holder found is written in « Changements ». The banner, common
knowledge, and the holder found also open « Mes investigations » and
« Mes recherches », and « Mes recherches » exists only when a location is found.

All assertions are UI-only, so the file runs under UI_ONLY=1.

Setup (TestConfig, one load, three ends of turn)
  PASSIVEVAL is raised to 12, so every agent on a fixed value beats the zone
  defence (6, plus one per agent of the holder there) by more than 2 and reads
  the holder's number AND name. Rolled values stay at 3 (MINROLL = MAXROLL = 3).

  Theta-Artefacts (has locations, Civic-Site at difficulty 0) : banner Beta, held by Golf.
    Artefact_Searcher_Echo   turn 0 defend_location, turn 1 investigate
    Artefact_Worker_Foxtrot  passive on both turns
  Beta-Combat (no location) : nothing on turn 0, banner Beta and held by Golf on turn 1.
    Chain_E  defend_location on both turns (the gm shortcut targets Echo-Base from another zone)
    Chain_F  passive on both turns

  Turn 1 also sets locationSearchActionsList to 'investigate' and
  zoneHolderSearchActionsList to 'passive','defend_location'. The two lists are
  then disjoint, so each agent proves which list its report follows. The
  investigating agent rolls 3 + 4 = 7 against a defence of 6 : it would read the
  holder if its action were listed.

  Turn 2 lists 'hide', 'passive' and 'investigate' for the holder search, puts
  PASSIVEVAL back to 3 and raises HIDE_ENQUETE_FLAT_BONUS to 20 :
    Chain_F                  hides, and finds the holder and nothing else
    Artefact_Searcher_Echo   7 against 6, reads the holder's number, not the name
    Artefact_Worker_Foxtrot  3 against 6, reads no holder

Run:
    python3 -m pytest tests/test_investigation_split_e2e.py -v
"""
import re

import pytest

from conftest import PHP_BASE_URL, ensure_gm_login
from helpers import (
    DB_AVAILABLE, assert_no_collected_php_errors, clear_ui_caches, end_turn,
    load_minimal_data, load_scenario_via_admin, register_php_error_listener,
    safe_goto, set_config_via_ui, ui_defend_location, ui_hide_click, ui_investigate,
    ui_known_locations_for_controller, ui_location_id, worker_report_html,
)

HOLDER_TEXT = "est défendu par le réseau"
HOLDER_NAME_TEXT = "les hommes de <strong>Lord Golf</strong>"
BANNER_TEXT = "est sous la bannière"
AGENTS = ("Artefact_Searcher_Echo", "Artefact_Worker_Foxtrot", "Chain_E", "Chain_F")

_state = {}


def _sections(html, title):
    """Every « title » report block of an agent's page, one per turn that has it."""
    return re.findall(rf"{title} : </h4>(.*?)(?=<h4|</div>)", html, re.S)


def _sections_of_turn(html, turn, title):
    """The « title » blocks of one turn, an empty list when that turn has none."""
    week = re.split(r'<h4 class="subtitle is-5">', html)
    block = next(part for part in week if re.match(rf"[^<]* {turn} : ", part))
    return _sections(block, title)


def _changes_of_turn(html, turn):
    """The « Changements » block of one turn."""
    return _sections_of_turn(html, turn, "Changements")[0]


def _set_zone(page, zone_name, claimer, holder):
    """Set a zone's banner and holder from the admin page, by controller lastname."""
    safe_goto(page, f"{PHP_BASE_URL}/zones/management_zones.php")
    row = page.locator(f"tr:has(td:text-is('{zone_name}'))")
    for field, lastname in (("claimer_id", claimer), ("holder_id", holder)):
        select = row.locator(f"select[name='{field}']")
        value = select.locator("option", has_text=lastname).first.get_attribute("value")
        select.select_option(value)
    row.locator("button[type='submit']").click()
    page.wait_for_load_state("load")


def _snapshot(page):
    """The report page of every watched agent, and what their factions know."""
    return {
        "html": {name: worker_report_html(page, name, base_url=PHP_BASE_URL) for name in AGENTS},
        "known": {
            faction: ui_known_locations_for_controller(page, faction, base_url=PHP_BASE_URL)
            for faction in ("Echo", "Foxtrot")
        },
    }


@pytest.fixture(scope="module", autouse=True)
def split_state(browser):
    """Play the two turns once and snapshot the pages after each."""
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
        set_config_via_ui(page, "locationAttackMode", "agent_attack_defence", base_url=PHP_BASE_URL)
        set_config_via_ui(page, "PASSIVEVAL", "12", base_url=PHP_BASE_URL)
        _set_zone(page, "Theta-Artefacts", "Beta", "Golf")

        safe_goto(page, f"{PHP_BASE_URL}/base/systemPresentation.php")
        _state["guide_default"] = " ".join(page.locator("body").text_content().split())

        echo_base = ui_location_id(page, "Echo-Base", base_url=PHP_BASE_URL)
        ui_defend_location(page, "Artefact_Searcher_Echo", echo_base, base_url=PHP_BASE_URL)
        ui_defend_location(page, "Chain_E", echo_base, base_url=PHP_BASE_URL)
        end_turn(page)
        _state["first"] = _snapshot(page)

        set_config_via_ui(page, "locationSearchActionsList", "'investigate'", base_url=PHP_BASE_URL)
        set_config_via_ui(page, "zoneHolderSearchActionsList", "'passive','defend_location'", base_url=PHP_BASE_URL)
        _set_zone(page, "Beta-Combat", "Beta", "Golf")
        safe_goto(page, f"{PHP_BASE_URL}/base/systemPresentation.php")
        _state["guide_narrowed"] = " ".join(page.locator("body").text_content().split())

        ui_investigate(page, "Artefact_Searcher_Echo", base_url=PHP_BASE_URL)
        end_turn(page)
        _state["second"] = _snapshot(page)

        set_config_via_ui(page, "PASSIVEVAL", "3", base_url=PHP_BASE_URL)
        set_config_via_ui(page, "HIDE_ENQUETE_FLAT_BONUS", "20", base_url=PHP_BASE_URL)
        set_config_via_ui(page, "zoneHolderSearchActionsList", "'hide','passive','investigate'", base_url=PHP_BASE_URL)
        safe_goto(page, f"{PHP_BASE_URL}/base/systemPresentation.php")
        _state["guide_hide"] = " ".join(page.locator("body").text_content().split())
        ui_hide_click(page, "Chain_F", base_url=PHP_BASE_URL)
        ui_investigate(page, "Artefact_Searcher_Echo", base_url=PHP_BASE_URL)
        end_turn(page)
        _state["third"] = _snapshot(page)

        assert_no_collected_php_errors(page)
        yield
    finally:
        try:
            set_config_via_ui(page, "locationAttackMode", "immediate", base_url=PHP_BASE_URL)
            set_config_via_ui(page, "PASSIVEVAL", "3", base_url=PHP_BASE_URL)
            set_config_via_ui(page, "HIDE_ENQUETE_FLAT_BONUS", "4", base_url=PHP_BASE_URL)
            set_config_via_ui(page, "locationSearchActionsList", "'passive','investigate'", base_url=PHP_BASE_URL)
            set_config_via_ui(page, "zoneHolderSearchActionsList", "'passive','investigate','defend_location'",
                              base_url=PHP_BASE_URL)
        finally:
            context.close()


class TestGuardWithDefaultLists:
    """A guard and a watcher share Theta-Artefacts, where Civic-Site is trivial to find."""

    def test_guard_still_sees_enemy_agents(self):
        sections = _sections(_state["first"]["html"]["Artefact_Searcher_Echo"], "Mes investigations")
        assert len(sections) == 1 and "Artefact_Worker_Foxtrot" in sections[0], (
            f"a guard must still report the enemy agents of its zone; got {sections}"
        )

    def test_guard_finds_no_location(self):
        sections = _sections(_state["first"]["html"]["Artefact_Searcher_Echo"], "Mes recherches")
        assert sections == [], f"a guard finds no location, so it has no research block; got {sections}"
        assert "Civic-Site" not in _state["first"]["known"]["Echo"], (
            "a location the guard did not search must not join its faction's known locations"
        )

    def test_watcher_still_finds_the_location(self):
        """Positive control : the same place, the same turn, found by a passive agent."""
        sections = _sections(_state["first"]["html"]["Artefact_Worker_Foxtrot"], "Mes recherches")
        assert len(sections) == 1 and "Civic-Site" in sections[0], (
            f"a passive agent must still find locations; got {sections}"
        )
        assert "Civic-Site" in _state["first"]["known"]["Foxtrot"]

    @pytest.mark.parametrize("lastname", ["Artefact_Searcher_Echo", "Artefact_Worker_Foxtrot"])
    def test_holder_joins_the_action_sentence(self, lastname):
        section = _changes_of_turn(_state["first"]["html"][lastname], 0)
        assert section.count(HOLDER_TEXT) == 1, f"{lastname} should read the holder once; got {section}"
        assert HOLDER_NAME_TEXT in section, f"{lastname} should read the holder's name; got {section}"
        assert section.index("sous la bannière") < section.index(HOLDER_TEXT), (
            f"the holder should follow the action and its banner; got {section}"
        )

    @pytest.mark.parametrize("lastname,title,found", [
        ("Artefact_Searcher_Echo", "Mes investigations", "Artefact_Worker_Foxtrot"),
        ("Artefact_Worker_Foxtrot", "Mes recherches", "Civic-Site"),
    ])
    def test_search_blocks_open_with_banner_and_holder(self, lastname, title, found):
        section = _sections(_state["first"]["html"][lastname], title)[0]
        assert section.index(BANNER_TEXT) < section.index(HOLDER_TEXT) < section.index(found), (
            f"« {title} » should open with the banner then the holder; got {section}"
        )
        assert section.count(HOLDER_TEXT) == 1, f"{lastname} should read the holder once; got {section}"
        assert HOLDER_NAME_TEXT in section, (
            f"{lastname} beats the zone defence by more than 2 and should read the holder's name; got {section}"
        )
        assert section.count(BANNER_TEXT) == 1, f"{lastname} should read the banner once; got {section}"

    @pytest.mark.parametrize("lastname", ["Artefact_Searcher_Echo", "Artefact_Worker_Foxtrot"])
    def test_banner_is_common_knowledge(self, lastname):
        section = _changes_of_turn(_state["first"]["html"][lastname], 0)
        assert "sous la bannière" in section and "Beta" in section, (
            f"every active agent should read the banner in « Changements »; got {section}"
        )


class TestZoneWithoutLocation:
    """Beta-Combat shelters no location : only its holder is worth a report."""

    @pytest.mark.parametrize("lastname", ["Chain_E", "Chain_F"])
    def test_unheld_zone_names_no_holder(self, lastname):
        assert HOLDER_TEXT not in _state["first"]["html"][lastname], f"nobody holds the zone of {lastname}"

    @pytest.mark.parametrize("lastname", ["Chain_E", "Chain_F"])
    def test_holder_is_found(self, lastname):
        html = _state["second"]["html"][lastname]
        section = _changes_of_turn(html, 1)
        assert HOLDER_TEXT in section and HOLDER_NAME_TEXT in section, (
            f"{lastname} should find the holder of a zone without location; got {section}"
        )
        assert _sections(html, "Mes recherches") == [], f"{lastname} has no location to report"


class TestDisjointLists:
    """Locations for 'investigate' only, holder for the others : each search follows its own list."""

    def test_investigating_agent_finds_the_location(self):
        sections = _sections(_state["second"]["html"]["Artefact_Searcher_Echo"], "Mes recherches")
        assert len(sections) == 1 and "Civic-Site" in sections[0], (
            f"only the turn spent investigating should have a research block; got {sections}"
        )
        assert "Civic-Site" in _state["second"]["known"]["Echo"]

    def test_investigating_agent_no_longer_finds_the_holder(self):
        sections = _sections(_state["second"]["html"]["Artefact_Searcher_Echo"], "Mes recherches")
        investigated = [section for section in sections if "Civic-Site" in section]
        assert len(investigated) == 1, f"the turn spent investigating names the location; got {sections}"
        assert HOLDER_TEXT not in investigated[0], (
            f"an action outside zoneHolderSearchActionsList must not find the holder; got {investigated[0]}"
        )
        html = _state["second"]["html"]["Artefact_Searcher_Echo"]
        assert HOLDER_TEXT not in _changes_of_turn(html, 1)
        agents_block = _sections_of_turn(html, 1, "Mes investigations")[0]
        assert BANNER_TEXT in agents_block and HOLDER_TEXT not in agents_block, (
            f"« Mes investigations » should give the banner alone; got {agents_block}"
        )
        assert BANNER_TEXT in investigated[0], f"the banner does not depend on the holder search; got {investigated[0]}"

    def test_watcher_keeps_the_holder_but_finds_no_location(self):
        sections = _sections(_state["second"]["html"]["Artefact_Worker_Foxtrot"], "Mes recherches")
        assert len(sections) == 1 and "Civic-Site" in sections[0], (
            f"only the first turn, before the change, should have a research block; got {sections}"
        )
        for turn in (0, 1):
            section = _changes_of_turn(_state["second"]["html"]["Artefact_Worker_Foxtrot"], turn)
            assert HOLDER_TEXT in section, f"the holder search must not depend on the location search; got {section}"


class TestHolderSearchAlone:
    """An action can search the holder and nothing else, and the thresholds decide what it reads."""

    def test_hiding_agent_finds_the_holder_only(self):
        html = _state["third"]["html"]["Chain_F"]
        section = _changes_of_turn(html, 2)
        assert "Beta-Combat</strong> est défendu par le réseau" in section and HOLDER_NAME_TEXT in section, (
            f"'hide' is listed for the holder search and should find it; got {section}"
        )
        for title in ("Mes investigations", "Mes recherches"):
            assert _sections_of_turn(html, 2, title) == [], f"'hide' is in no other list, so no « {title} »"

    def test_small_margin_gives_the_number_without_the_name(self):
        section = _changes_of_turn(_state["third"]["html"]["Artefact_Searcher_Echo"], 2)
        assert HOLDER_TEXT in section and "les hommes de" not in section, (
            f"a margin of 1 gives the network number only; got {section}"
        )

    def test_enquiry_below_the_defence_gives_no_holder(self):
        section = _changes_of_turn(_state["third"]["html"]["Artefact_Worker_Foxtrot"], 2)
        assert "sous la bannière" in section and HOLDER_TEXT not in section, (
            f"a listed action still has to beat the zone defence; got {section}"
        )


class TestGuideFollowsTheLists:
    """The player guide names what each action finds, from the same lists."""

    def test_default_lists(self):
        guide = _state["guide_default"]
        assert re.search(r"Il peut tout de même repérer les agents, les lieux secrets et le réseau qui tient", guide)
        assert "L'agent se fait oublier et ne cherche rien." in guide
        assert re.search(r"Il peut en même temps repérer les agents et le réseau qui tient", guide), (
            "the guide must not promise locations to a guard"
        )

    def test_disjoint_lists(self):
        guide = _state["guide_narrowed"]
        assert re.search(r"Il peut tout de même repérer les agents et le réseau qui tient", guide), (
            "a passive agent should no longer be said to find locations"
        )
        assert re.search(r"Il peut repérer les agents et les lieux secrets\.", guide)

    def test_listed_hide_is_said_to_search(self):
        guide = _state["guide_hide"]
        assert re.search(r"L'agent se fait oublier\. Il peut tout de même repérer le réseau qui tient", guide)
        assert "ne cherche rien" not in guide
