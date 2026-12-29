<?php

// Include-only page — block direct HTTP access.
if (realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit();
}

/**
 * Build what each agent of the turn reads about its zone : the banner, known to all, and the holder when the agent finds it.
 * Only the actions of zoneHolderSearchActionsList find the holder.
 *
 * @param PDO $pdo : database connection
 * @param int $turn_number : turn number the agents acted on
 *
 * @return array|false : [worker_id => ['zone_name', 'holder' (predicate only), 'status' (banner then holder)]], false when the zones could not be read
 */
function getZoneStatusTexts(PDO $pdo, int $turn_number): array|false
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with turn_number : ' . $turn_number, [], 'debug');

    $textForZoneType = getConfig($pdo, 'textForZoneType');
    $controllerNameDenominatorOf = getConfig($pdo, 'controllerNameDenominatorOf');

    $prefix = $_SESSION['GAME_PREFIX'];
    $holderSearchActions = getValidatedSearchActionsForSql($pdo, 'zoneHolderSearchActionsList');
    try {
        $stmt = $pdo->prepare("
            SELECT
                wa.worker_id AS searcher_id,
                CASE WHEN wa.action_choice IN ($holderSearchActions) THEN 1 ELSE 0 END AS searches_holder,
                z.name AS zone_name,
                z.claimer_controller_id AS zone_claimer_controller_id,
                CONCAT(zcc.firstname, ' ', zcc.lastname) AS zone_claimer_controller_name,
                z.holder_controller_id AS zone_holder_controller_id,
                CONCAT(zhc.firstname, ' ', zhc.lastname) AS zone_holder_controller_name,
                (wa.enquete_val - z.calculated_defence_val) AS zone_discovery_diff
            FROM {$prefix}worker_actions wa
            JOIN {$prefix}zones z ON z.id = wa.zone_id
            LEFT JOIN {$prefix}controllers zcc ON z.claimer_controller_id = zcc.id
            LEFT JOIN {$prefix}controllers zhc ON z.holder_controller_id = zhc.id
            WHERE wa.turn_number = :turn_number
        ");
        $stmt->bindParam(':turn_number', $turn_number, PDO::PARAM_INT);
        $stmt->execute();
        $zoneRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT searchers/zones Failed: ' . $e->getMessage(), ['turn_number' => $turn_number], 'error');
        return false;
    }

    $zoneTexts = [];
    foreach ($zoneRows as $zoneRow) {
        $holderText = '';
        if (!empty($zoneRow['searches_holder']) && !empty($zoneRow['zone_holder_controller_id']) && (int) $zoneRow['zone_discovery_diff'] > 0) {
            $holderText = sprintf(
                'est défendu par le réseau <strong> %s </strong>',
                $zoneRow['zone_holder_controller_id']
            );
            if ((int) $zoneRow['zone_discovery_diff'] > 2) {
                $holderText .= sprintf(", les hommes de <strong>%s</strong>", $zoneRow['zone_holder_controller_name']);
            }
            $holderText .= ".";
        }
        $bannerText = empty($zoneRow['zone_claimer_controller_id'])
            ? ''
            : sprintf("Ce %s est sous la bannière %s <strong> %s </strong>. ", $textForZoneType, $controllerNameDenominatorOf, $zoneRow['zone_claimer_controller_name']);

        $zoneTexts[$zoneRow['searcher_id']] = [
            'zone_name' => $zoneRow['zone_name'],
            'holder' => $holderText,
            'status' => $bannerText . ($holderText === '' ? '' : sprintf('Ce %s %s', $textForZoneType, $holderText)),
        ];
    }

    return $zoneTexts;
}

/**
 * Resolves the end-of-turn zone holder search : tells in « Changements » who holds the zone, to the agents who find it.
 *
 * @param PDO $pdo : database connection
 * @param array $mechanics : mechanics row (needs turncounter)
 *
 * @return bool : true when the loop completed, false when the zones could not be read or a report not written
 */
function zoneHolderSearchMechanic(PDO $pdo, array $mechanics): bool
{
    if (strtolower((string) getConfig($pdo, 'DEBUG_REPORT')) == 'true') {
        $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;
    }
    game_error_log(__FUNCTION__, 'START with turncounter : ' . $mechanics['turncounter'], ['mechanics' => $mechanics], 'debug');

    echo '<div><h3>zoneHolderSearchMechanic :</h3>';
    $turn_number = $mechanics['turncounter'];
    echo "turn_number : $turn_number <br>";

    $textForZoneType = getConfig($pdo, 'textForZoneType');
    $zoneTexts = getZoneStatusTexts($pdo, (int) $turn_number);
    if ($zoneTexts === false) {
        return false;
    }

    foreach ($zoneTexts as $worker_id => $zoneText) {
        if ($zoneText['holder'] === '') {
            continue;
        }
        // On its own line and naming the zone, as a combat story may stand just before.
        $holderSentence = sprintf('<br/>Le %s <strong>%s</strong> %s', $textForZoneType, $zoneText['zone_name'], $zoneText['holder']);
        if (!updateWorkerAction($pdo, $worker_id, $turn_number, null, ['life_report' => $holderSentence])) {
            game_error_log(__FUNCTION__, 'updateWorkerAction failed', ['worker_id' => $worker_id, 'turn_number' => $turn_number], 'warning');
            return false;
        }
    }

    game_error_log(__FUNCTION__, 'DONE with turncounter : ' . $turn_number, ['zoneTexts_count' => count($zoneTexts)], 'debug');

    echo '<p> zoneHolderSearchMechanic : DONE </p> </div>';
    return true;
}
