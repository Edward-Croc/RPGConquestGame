<?php

require_once '../base/basePHP.php';
$pageName = 'zones_action';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_banner'])) {
    $session_controller_id = (int) ($_SESSION['controller']['id'] ?? 0);
    if (empty($_SESSION['logged_in']) || $session_controller_id === 0 || getConfig($gameReady, 'claimMode') !== 'influence') {
        game_error_log('zones_action_page', 'Banner change refused', ['controller_id' => $session_controller_id], 'warning');
        refuseRequest(403);
    }

    $zone_id = $_POST['zone_id'] ?? null;
    $banner = $_POST['banner_controller_id'] ?? null;
    $offeredBanners = array_map('strval', array_column(getControllers($gameReady) ?? [], 'id'));
    if (!is_string($zone_id) || !ctype_digit($zone_id) || !is_string($banner) || !in_array($banner, array_merge(['null'], $offeredBanners), true)) {
        game_error_log('zones_action_page', 'Malformed banner change', ['controller_id' => $session_controller_id], 'warning');
        refuseRequest(400);
    }

    $result = setZoneBanner($gameReady, (int) $zone_id, $session_controller_id, $banner === 'null' ? null : (int) $banner);
    if ($result === 'already_changed') {
        $thisTurnText = strtolower(getConfig($gameReady, 'timeDenominatorThis') . ' ' . getConfig($gameReady, 'timeValue'));
        refuseRequest(403, 'La bannière a déjà été changée ' . $thisTurnText . '.');
    }
    if (!in_array($result, ['changed', 'same'], true)) {
        game_error_log('zones_action_page', 'Banner change refused : ' . $result, ['zone_id' => (int) $zone_id, 'controller_id' => $session_controller_id], 'warning');
        refuseRequest(403);
    }
    header(sprintf('Location: /%s/zones/action.php#zone-%d', $_SESSION['FOLDER'], (int) $zone_id));
    exit();
}

require_once '../base/baseHTML.php';
require_once '../zones/view.php';
