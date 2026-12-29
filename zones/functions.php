<?php

/**
 * Recupere le nom de la zone
 *
 * @param PDO $pdo : database connection
 * @param int $zone_id : zone id
 *
 * @return string|null : zone name or NULL on failure
 */
function getZoneName(PDO $pdo, int $zone_id): string|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with zone_id : ' . $zone_id, [], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    try {
        $sql = "SELECT name FROM {$prefix}zones AS z WHERE id=$zone_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT zone name failed', ['zone_id' => $zone_id, 'error' => $e->getMessage()]);
        return null;
    }
    // Fetch the results
    $zone = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return $zone[0]['name'];
}

/**
 * Return a location's display name, or null when there is none to show.
 *
 * @param PDO $pdo : database connection
 * @param int $location_id : location id
 * @return string|null : the name, or null when absent, empty or on DB failure
 */
function getLocationName(PDO $pdo, int $location_id): string|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with location_id : ' . $location_id, [], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    try {
        $stmt = $pdo->prepare("SELECT name FROM {$prefix}locations WHERE id = :id LIMIT 1");
        $stmt->bindParam(':id', $location_id, PDO::PARAM_INT);
        $stmt->execute();
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT location name failed : ' . $e->getMessage(), ['location_id' => $location_id], 'warning');
        return null;
    }

    // Empty counts as absent, so callers' ?? fallback matches the ?: they had.
    $name = $stmt->fetchColumn();
    return empty($name) ? null : (string) $name;
}

/**
 * Return the location types the scenario names, read from the `locationTypeNames` key.
 *
 * Each entry is a [tag, name] pair of non-empty strings, and the first one is the type of a base.
 * A malformed pair is skipped with a warning ; when the first entry is malformed, or the key is
 * not a JSON list, the base type falls back to ['base', 'base'] at the head of the list.
 *
 * @param PDO $pdo : database connection
 *
 * @return array : list of [tag, name] pairs, never empty, the base type first
 */
function getLocationTypeNames(PDO $pdo): array
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', [], 'debug');

    $value = getConfig($pdo, 'locationTypeNames');
    $decoded = json_decode((string) $value, true);
    if (!is_array($decoded) || $decoded !== array_values($decoded)) {
        game_error_log(__FUNCTION__, 'locationTypeNames is not a JSON list, falling back to the base type', ['value' => $value], 'warning');
        $decoded = [];
    }

    $pairs = [];
    foreach ($decoded as $index => $pair) {
        $isPair = is_array($pair) && array_keys($pair) === [0, 1]
            && is_string($pair[0]) && $pair[0] !== '' && is_string($pair[1]) && $pair[1] !== '';
        if ($isPair) {
            $pairs[] = $pair;
            continue;
        }
        game_error_log(__FUNCTION__, 'malformed locationTypeNames pair skipped', ['index' => $index, 'pair' => $pair], 'warning');
    }
    // Only the first entry may name the base type : a later pair never takes its place.
    if ($pairs === [] || $pairs[0] !== $decoded[0]) {
        array_unshift($pairs, ['base', 'base']);
    }

    game_error_log(__FUNCTION__, 'DONE', ['pairs' => $pairs], 'debug');

    return $pairs;
}

/**
 * Function to get ZONEs and return as an array
 *
 * @param PDO $pdo : database connection
 * @param int|null $controller_id : filter on claimer controller id
 * @param int|null $holder_controller_id : filter on holder controller id
 * @param int|null $zone_id : filter on zone id
 *
 * @return array|null $zonesArray or NULL on failure
 */
function getZonesArray(PDO $pdo, int|null $controller_id = null, int|null $holder_controller_id = null, int|null $zone_id = null): array|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', ['controller_id' => $controller_id, 'holder_controller_id' => $holder_controller_id, 'zone_id' => $zone_id], 'debug');

    $zonesArray = array();
    $prefix = $_SESSION['GAME_PREFIX'];

    try {

        $where_clauses = "";
        if (!empty($controller_id) || !empty($holder_controller_id)) {
            $where_clauses .= (!empty($zone_id)) ? "AND (" : " WHERE (";
            $where_clauses .= (!empty($controller_id)) ? "c.id = :controler_id" : "";
            $where_clauses .= (!empty($holder_controller_id) && !empty($controller_id)) ? " OR " : "";
            $where_clauses .= (!empty($holder_controller_id)) ? " h.id = :holder_controller_id" : "";
            $where_clauses .= ")";
        }

        $sql = sprintf(
            "SELECT
                z.id AS zone_id,
                c.id AS controller_id,
                h.id AS holder_controller_id,
                z.*,
                c.lastname as claimer_lastname,
                c.firstname as claimer_firstname,
                h.lastname as holder_lastname,
                h.firstname as holder_firstname
            FROM {$prefix}zones AS z
            LEFT JOIN {$prefix}controllers AS c ON c.id = z.claimer_controller_id
            LEFT JOIN {$prefix}controllers AS h ON h.id = z.holder_controller_id
            %s %s
            ORDER BY z.id ASC",
            (!empty($zone_id)) ? "WHERE z.id = :zone_id" : "",
            $where_clauses,
        );
        $stmt = $pdo->prepare($sql);
        if (!empty($zone_id)) {
            $stmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
        }
        if (!empty($controller_id)) {
            $stmt->bindParam(':controler_id', $controller_id, PDO::PARAM_INT);
        }
        if (!empty($holder_controller_id)) {
            $stmt->bindParam(':holder_controller_id', $holder_controller_id, PDO::PARAM_INT);
        }
        // Execute the statement
        $stmt->execute();
        // Fetch the results
        $zonesArray = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT zones failed', ['controller_id' => $controller_id, 'holder_controller_id' => $holder_controller_id, 'zone_id' => $zone_id, 'error' => $e->getMessage()]);
        return null;
    }

    return $zonesArray;
}

/**
 * Unified visibility gate covering both is_hidden (persistent) and hide_turn_zero (turn-0).
 * $bypassVisibility: true only in god-view (privileged session without a controller selected).
 * Otherwise holder/claimer sees their own hidden zones; hide_turn_zero becomes public past turn 0.
 *
 * @param PDO $pdo : database connection
 * @param array $zone : zone row (must include is_hidden, hide_turn_zero, holder_controller_id, claimer_controller_id)
 * @param int|null $controller_id : viewer controller id (null when no controller selected)
 * @param bool $bypassVisibility : true in god-view (privileged, no controller)
 *
 * @return bool : true when the controller may see the zone
 */
function canControllerSeeZone(PDO $pdo, array $zone, int|null $controller_id, bool $bypassVisibility): bool
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', ['zone' => $zone, 'controller_id' => $controller_id, 'bypassVisibility' => $bypassVisibility], 'debug');

    if ($bypassVisibility) {
        return true;
    }
    $isHidden = !empty($zone['is_hidden']);
    $hideTurn0 = !empty($zone['hide_turn_zero']);
    if (!$isHidden && !$hideTurn0) {
        return true;
    }
    if (!$isHidden) {
        static $turn = null;
        if ($turn === null) {
            $mechanics = getMechanics($pdo);
            $turn = (int)($mechanics['turncounter'] ?? 0);
        }
        if ($turn > 0) {
            return true;
        }
    }
    $holderId = isset($zone['holder_controller_id']) ? (int)$zone['holder_controller_id'] : null;
    $claimerId = isset($zone['claimer_controller_id']) ? (int)$zone['claimer_controller_id'] : null;
    return $controller_id !== null && ($holderId === $controller_id || $claimerId === $controller_id);
}

/**
 * Function to prepare the zone selector from à list of zones
 *
 * @param PDO $pdo : database connection
 * @param array $zonesArray : list of zones (as returned by getZonesArray)
 * @param int|null $selectedID : ID of the selected zone (optional)
 * @param bool $showText : default false -> render the label above the select
 * @param bool $place_holder : default false -> start with an empty option
 * @param bool $hideZones : default false -> filter zones through canControllerSeeZone
 *
 * @return string $showZoneSelect : HTML markup (empty string when zonesArray is empty)
 */
function showZoneSelect(PDO $pdo, array $zonesArray, int|null $selectedID = null, bool $showText = false, bool $place_holder = false, bool $hideZones = false): string
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', ['zonesArray' => $zonesArray, 'selectedID' => $selectedID, 'showText' => $showText, 'place_holder' => $place_holder, 'hideZones' => $hideZones], 'debug');

    $mechanics = getMechanics($pdo);
    $turn_number = $mechanics['turncounter'];

    if (empty($zonesArray)) {
        return '';
    }

    $sessionCid = isset($_SESSION['controller']['id']) ? (int)$_SESSION['controller']['id'] : null;
    $bypassVisibility = !empty($_SESSION['is_privileged']) && $sessionCid === null;

    $zoneOptions = '';
    foreach ($zonesArray as $zone) {
        if ($hideZones && !canControllerSeeZone($pdo, $zone, $sessionCid, $bypassVisibility)) {
            continue;
        }

        // Build the zone label.
        $zoneLabel = htmlspecialchars($zone['name']);
        // If a claimer exists, add the claimer's lastname.
        if (!empty($zone['controller_id'])) {
            $zoneLabel .= sprintf(' (%s)', htmlspecialchars($zone['claimer_lastname']));
        }
        // If the controller is the holder, add the "contrôlé.e" text.
        if ($sessionCid !== null && !empty($zone['holder_controller_id'])
            && (int) $zone['holder_controller_id'] === $sessionCid) {
            $zoneLabel .= ' — contrôlé.e';
        }
        $zoneOptions .= sprintf(
            '<option value="%1$s" %3$s >%2$s</option>',
            htmlspecialchars($zone['zone_id']),
            $zoneLabel,
            ($selectedID !== null && $zone['zone_id'] == $selectedID) ? 'selected' : '',
        );
    }

    $label = $showText ? ucfirst(htmlspecialchars(getConfig($pdo, 'textForZoneType'))) : '';

    $showZoneSelect = sprintf(
        '
            %s
            <div class="control for-select">
                <div class="select is-fullwidth">
                    <select id="zoneSelect" name="zone_id">
                        %s
                        %s
                    </select>
                </div>
            </div>
        ',
        $label ? '<label class="label" for="zoneSelect">'.$label.'</label>' : '',
        $place_holder ? '<option value="">Sélectionner une zone</option>' : '',
        $zoneOptions
    );

    game_error_log(__FUNCTION__, 'DONE', ['showZoneSelect' => $showZoneSelect], 'debug');

    return $showZoneSelect;
}

/**
 * Function to get Locations and return as an array
 *
 * @param PDO $pdo : database connection
 *
 * @return array|null $locationsArray or NULL on failure
 */
function getLocationsArray(PDO $pdo): array|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', [], 'debug');

    $locationsArray = array();
    $prefix = $_SESSION['GAME_PREFIX'];

    try {
        $sql = "SELECT l.id AS id, z.id AS zone_id, z.name AS zone_name, l.*
            FROM {$prefix}locations AS l
            JOIN {$prefix}zones AS z ON l.zone_id = z.id
            ORDER BY z.id, l.id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT locations failed', ['error' => $e->getMessage()]);
        return null;
    }

    // Fetch the results
    $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Store locations in the array
    foreach ($locations as $location) {
        $locationsArray[] = $location;
    }

    return $locationsArray;
}

/**
 * Function to recalculateZoneDefence
 *
 * Recompute zones.calculated_defence_val for every zone.
 * Dispatches on claimMode:
 * - 'worker': SQL formula (z.defence_val + COUNT of holder's active workers).
 * - 'worker_leader' and 'influence': calculateControllerValue('ZoneDefence', ...) per zone.
 * - any other value: no-op (echoes "not supported, skipped" and returns true).
 *
 * @param PDO $pdo : database connection
 * @param array $mechanics : mechanics array (must include turncounter)
 *
 * @return bool : true on success, false on SQL failure
 */
function recalculateZoneDefence(PDO $pdo, array $mechanics): bool
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', ['mechanics' => $mechanics], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    $mode = getConfig($pdo, 'claimMode');

    echo '<div> <p> <h3> Calculate zone defense values: </h3> ';

    if (!in_array($mode, ['worker', 'worker_leader', 'influence'], true)) {
        echo "Mode '".htmlspecialchars((string)$mode)."' not supported, skipped</p></div>";
        return true;
    }

    if ($mode !== 'worker') {
        try {
            $zStmt = $pdo->prepare("SELECT id, holder_controller_id FROM {$prefix}zones");
            $zStmt->execute();
            $zones = $zStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($zones as $zone) {
                $holder = !empty($zone['holder_controller_id']) ? (int)$zone['holder_controller_id'] : null;
                $val = calculateControllerValue($pdo, 'ZoneDefence', (int)$zone['id'], $holder);
                $uStmt = $pdo->prepare("UPDATE {$prefix}zones SET calculated_defence_val = :val WHERE id = :id");
                $uStmt->bindParam(':val', $val, PDO::PARAM_INT);
                $uStmt->bindParam(':id', $zone['id'], PDO::PARAM_INT);
                $uStmt->execute();
            }
        } catch (PDOException $e) {
            game_error_log(__FUNCTION__, $mode . ' recompute failed', ['error' => $e->getMessage()]);
            return false;
        }
        echo 'DONE (' . $mode . ') </p></div>';
        return true;
    }

    // Default mode 'worker'
    try {
        $sql = '';
        if ($_SESSION['DBTYPE'] == 'postgres') {
            $sql = "UPDATE {$prefix}zones
                SET calculated_defence_val = defence_val + subquery.worker_count
                FROM (
                    SELECT
                        z.id AS zone_id,
                        COALESCE(COUNT(w.id), 0) AS worker_count
                    FROM
                        {$prefix}zones z
                    LEFT JOIN
                        {$prefix}workers w ON w.zone_id = z.id
                    LEFT JOIN
                        {$prefix}worker_actions wa ON wa.worker_id = w.id
                    LEFT JOIN
                        {$prefix}controller_worker cw ON cw.worker_id = w.id
                    WHERE
                        z.holder_controller_id = cw.controller_id
                        AND wa.action_choice IN (%s)
                        AND wa.turn_number = :turn_number
                    GROUP BY
                        z.id
                ) AS subquery
                WHERE {$prefix}zones.id = subquery.zone_id
            ";
        }
        if ($_SESSION['DBTYPE'] == 'mysql') {
            $sql = "UPDATE {$prefix}zones z
                JOIN (
                    SELECT z.id AS zone_id,
                        COALESCE(COUNT(w.id), 0) AS worker_count
                    FROM {$prefix}zones z
                    LEFT JOIN {$prefix}workers w ON w.zone_id = z.id
                    LEFT JOIN {$prefix}worker_actions wa ON wa.worker_id = w.id
                    LEFT JOIN {$prefix}controller_worker cw ON cw.worker_id = w.id
                    WHERE z.holder_controller_id = cw.controller_id
                    AND wa.action_choice IN (%s)
                    AND wa.turn_number = :turn_number
                    GROUP BY z.id
                ) AS subquery ON z.id = subquery.zone_id
                SET z.calculated_defence_val = z.defence_val + subquery.worker_count
            ";
        }
        $active_actions = "'".implode("','", ACTIVE_ACTIONS)."'";

        $sql = sprintf($sql, $active_actions);
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':turn_number', $mechanics['turncounter'], PDO::PARAM_INT);
        $stmt->execute();

    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'worker recompute failed', ['sql' => $sql, 'error' => $e->getMessage()]);
        return false;
    }
    echo 'DONE </p></div>';
    return true;
}

/**
 * Function to recalculateBaseDefence
 *
 * @param PDO $pdo : database connection
 *
 * @return bool : true on success, false on SQL failure
 */
function recalculateBaseDefence(PDO $pdo): bool
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', [], 'debug');

    echo "<div><h3>Recalculating base defence</h3><br />";
    $prefix = $_SESSION['GAME_PREFIX'];

    // Get all bases with their controller and zone
    $sql = "SELECT id, controller_id, zone_id FROM {$prefix}locations WHERE is_base = True";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $bases = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($bases as $base) {
        $controller_id = $base['controller_id'];
        $zone_id = $base['zone_id'];
        $id = $base['id'];

        $new_diff = calculateSecretLocationDiscoveryDiff($pdo, $zone_id, $id, $controller_id);

        try {
            // Update base with new difficulty
            $update_sql = "
                UPDATE {$prefix}locations
                SET discovery_diff = :new_diff
                WHERE id = :id
            ";
            $update_stmt = $pdo->prepare($update_sql);
            $update_stmt->execute([
                ':new_diff' => $new_diff,
                ':id' => $base['id']
            ]);
        } catch (PDOException $e) {
            game_error_log(__FUNCTION__, 'UPDATE locations discovery_diff failed', ['sql' => $sql, 'error' => $e->getMessage()]);
            return false;
        }

        game_error_log(__FUNCTION__, 'Updated base to difficulty', ['controller_id' => $controller_id, 'zone_id' => $zone_id, 'new_diff' => $new_diff], 'debug');
        echo sprintf("Updated base (C: %s, Z: %s) to difficulty: %s<br/>", $controller_id, $zone_id, $new_diff);
    }
    echo "</div>";
    return true;
}

/**
 * Calculate the value 'DEF, ATK, SEARCH, CLAIM, ZONE_DEFENCE' for the controller, and optionnal zone or location
 *
 * @param PDO $pdo : database connection
 * @param string $type : one of 'DiscoveryDiff' | 'Defence' | 'Attack' | 'Claim' | 'ZoneDefence'
 * @param int $zone_id : zone id
 * @param int|null $controller_id : actor controller id (null for anonymous)
 * @param int|null $location_id : location id (only for DiscoveryDiff / Defence on secret locations)
 *
 * @return int $value : computed value after all rules
 */
function calculateControllerValue(PDO $pdo, string $type, int $zone_id, int|null $controller_id = null, int|null $location_id = null): int
{
    if (strtolower((string) getConfig($pdo, 'DEBUG')) == 'true') {
        $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;
    }
    game_error_log(__FUNCTION__, 'START with type : ' . $type, ['zone_id' => $zone_id, 'controller_id' => $controller_id, 'location_id' => $location_id], 'debug');

    $value = 0;
    $prefix = $_SESSION['GAME_PREFIX'];

    $mechanics = getMechanics($pdo);
    $turn_number = $mechanics['turncounter'];

    // Base value
    $base = (int)getConfig($pdo, "base{$type}");
    $value = $base;
    game_error_log(__FUNCTION__, sprintf('%s (base) : %d', $type, $value), [], 'debug');

    // Add +1 if controller owns or claims the zone
    $zoneStmt = $pdo->prepare("
        SELECT holder_controller_id, claimer_controller_id 
        FROM {$prefix}zones 
        WHERE id = :zone_id
    ");
    $zoneStmt->execute([':zone_id' => $zone_id]);
    $zone = $zoneStmt->fetch(PDO::FETCH_ASSOC);

    // In claimMode influence, taking and holding a zone count presence their own way.
    $isInfluence = in_array($type, ['Claim', 'ZoneDefence'], true) && getConfig($pdo, 'claimMode') === 'influence';

    if ($controller_id !== null) {
        // Holders & Claimers
        if ($zone) {
            if ($isInfluence) {
                if ($zone['claimer_controller_id'] == $controller_id) {
                    $value += (int) getConfig($pdo, 'influenceBannerBonus');
                }
                if ($type === 'ZoneDefence' && $zone['holder_controller_id'] == $controller_id) {
                    $value += (int) getConfig($pdo, 'influenceHolderBonus');
                }
                game_error_log(__FUNCTION__, sprintf('%s (+banner and holder) : %d', $type, $value), [], 'debug');
            } elseif ($type === 'Claim') {
                if ($zone['claimer_controller_id'] == $controller_id && $zone['holder_controller_id'] != $controller_id) {
                    $vrBonus = (int) getConfig($pdo, 'claimVisibleToRealBonus');
                    $value += $vrBonus;
                    game_error_log(__FUNCTION__, sprintf('visibleToRealBonus +%d', $vrBonus), [], 'debug');
                }
            } else {
                // Si le controller n'est pas 0, '' ou NULL alors on peut comparer aux holders ou claimers
                if (!empty($controller_id) && ($zone['holder_controller_id'] == $controller_id || $zone['claimer_controller_id'] == $controller_id)) {
                    $value += 1;
                    game_error_log(__FUNCTION__, sprintf('%s (+zone control) : %d', $type, $value), [], 'debug');
                }
            }
        }

        // Powers
        $powerMultiplier = floatval(getConfig($pdo, "base{$type}AddPowers"));
        game_error_log(__FUNCTION__, sprintf('powerMultiplier : %f', $powerMultiplier), [], 'debug');
        $maxPowerBonus = (int)getConfig($pdo, "maxBonus{$type}Powers");
        game_error_log(__FUNCTION__, sprintf('maxPowerBonus : %d', $maxPowerBonus), [], 'debug');
        if ($powerMultiplier !== 0) {
            switch ($type) { // 'defence', 'attack' or 'enquete'
                case 'DiscoveryDiff':
                    $attribute = 'enquete';
                    break;
                case 'Defence':
                    $attribute = 'defence';
                    break;
                case 'Attack':
                    $attribute = 'attack';
                    break;
                default:
                    $attribute =  null;
                    break;
            }
            if (!empty($attribute)) {
                $power_list = getPowersByType($pdo, '3', $controller_id, false);
                $bonus = 0;
                foreach ($power_list as $power) {
                    $bonus += isset($power[$attribute]) ? ceil($power[$attribute] * $powerMultiplier) : 0;
                }
                if ($maxPowerBonus > 0) {
                    $bonus = min($bonus, $maxPowerBonus);
                }
                $value += $bonus;
                game_error_log(__FUNCTION__, sprintf('%s (+powers) : %d', $type, $value), [], 'debug');
            } else {
                game_error_log(__FUNCTION__, sprintf('%s : attribute is NULL', $type), [], 'warning');
            }
        }

        // Workers
        $workerMultiplier = floatval(getConfig($pdo, "base{$type}AddWorkers"));
        game_error_log(__FUNCTION__, sprintf('workerMultiplier : %f', $workerMultiplier), [], 'debug');
        $maxWorkerBonus = (int)getConfig($pdo, "maxBonus{$type}Workers");
        game_error_log(__FUNCTION__, sprintf('maxWorkerBonus : %d', $maxWorkerBonus), [], 'debug');
        if ($workerMultiplier !== 0) {
            $active_actions = "'".implode("','", ACTIVE_ACTIONS)."'";
            if ($isInfluence) {
                $defaultActions = $type === 'Claim' ? array_values(array_diff(ACTIVE_ACTIONS, ['hide'])) : ACTIVE_ACTIONS;
                $active_actions = validateActionChoiceListForSql(getConfig($pdo, "influence{$type}ActionsList"), ACTIVE_ACTIONS, $defaultActions);
            }
            $sql = sprintf('
                SELECT COUNT(w.id) AS worker_count
                FROM %1$sworkers w
                JOIN %1$scontroller_worker cw ON cw.worker_id = w.id
                JOIN %1$sworker_actions wa ON wa.worker_id = w.id AND wa.turn_number = :turn_number
                WHERE cw.controller_id = :controller_id
                AND w.zone_id = :zone_id
                AND wa.action_choice IN (%2$s)
            ', $prefix, $active_actions);
            game_error_log(__FUNCTION__, 'worker_count sql', ['sql' => $sql, 'controller_id' => $controller_id, 'zone_id' => $zone_id, 'turn_number' => $turn_number], 'debug');
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':controller_id', $controller_id, PDO::PARAM_INT);
            $stmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
            $stmt->bindParam(':turn_number', $turn_number, PDO::PARAM_INT);
            $stmt->execute();

            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            game_error_log(__FUNCTION__, 'worker_count result', ['result' => $result], 'debug');
            $worker_count = $result['worker_count'];
            game_error_log(__FUNCTION__, sprintf('worker_count: %s', $worker_count), [], 'debug');

            $bonus = ceil($worker_count * $workerMultiplier);
            if ($maxWorkerBonus > 0) {
                $bonus = min($bonus, $maxWorkerBonus);
            }
            $value += $bonus;
            game_error_log(__FUNCTION__, sprintf('%s (+workers) : %d', $type, $value), [], 'debug');
        }

        // Owned-locations term — fires only for 'Claim' and 'ZoneDefence' types
        // (controller's locations in this zone count toward the value).
        if ($type === 'Claim' || $type === 'ZoneDefence') {
            $ownedMultiplier = floatval(getConfig($pdo, "base{$type}AddOwnedLocations"));
            $maxOwnedBonus = (int)getConfig($pdo, "maxBonus{$type}OwnedLocations");
            if ($ownedMultiplier !== 0) {
                $ownedSql = "SELECT COUNT(*) AS n, SUM(CASE WHEN is_base THEN 1 ELSE 0 END) AS bases FROM {$prefix}locations
                    WHERE controller_id = :controller_id AND zone_id = :zone_id";
                $ownedStmt = $pdo->prepare($ownedSql);
                $ownedStmt->bindParam(':controller_id', $controller_id, PDO::PARAM_INT);
                $ownedStmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
                $ownedStmt->execute();
                $owned = $ownedStmt->fetch(PDO::FETCH_ASSOC);
                $owned_count = (int)($owned['n'] ?? 0);
                $ownedBonus = ceil($owned_count * $ownedMultiplier);
                if ($maxOwnedBonus > 0) {
                    $ownedBonus = min($ownedBonus, $maxOwnedBonus);
                }
                $value += $ownedBonus;
                if ($isInfluence) {
                    $value += (int)($owned['bases'] ?? 0) * (int) getConfig($pdo, 'influenceBaseBonus');
                }
                game_error_log(__FUNCTION__, sprintf('%s (+owned_locations) : %d', $type, $value), [], 'debug');
            }
        }

        // Supporting-agents bonus max(0, COUNT(workers in zone) - 1) × multiplier.
        // Rewards co-agents beyond the leader; only co-action workers count here.
        $supportMultiplier = floatval(getConfig($pdo, "base{$type}AddSupporting")) ?? 0;
        if (!$isInfluence && $supportMultiplier !== 0) {
            $supportAction =  null;
            $supportOnNth = 0;
            switch ($type) { // 'claim' or ZoneDefence
                case 'Claim':
                    $supportAction = 'claim';
                    $supportOnNth = 1;
                    break;
                case 'ZoneDefence':
                    $supportAction = 'claim';
                    break;
            }
            if ($supportAction != null) {
                $supportSql = "SELECT COUNT(*) AS n FROM {$prefix}workers w
                    JOIN {$prefix}controller_worker cw ON cw.worker_id = w.id
                    JOIN {$prefix}worker_actions wa ON wa.worker_id = w.id AND wa.turn_number = :turn_number
                    WHERE cw.controller_id = :controller_id
                        AND w.zone_id = :zone_id
                        AND wa.action_choice = '{$supportAction}'";
                $supportStmt = $pdo->prepare($supportSql);
                $supportStmt->bindParam(':controller_id', $controller_id, PDO::PARAM_INT);
                $supportStmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
                $supportStmt->bindParam(':turn_number', $turn_number, PDO::PARAM_INT);
                $supportStmt->execute();
                $count = (int)($supportStmt->fetch(PDO::FETCH_ASSOC)['n'] ?? 0);
                $supporters = max(0, $count - $supportOnNth);
                $supportBonus = ceil($supporters * $supportMultiplier);
                $value += $supportBonus;
                game_error_log(__FUNCTION__, sprintf('%s (+supporting_agents %d) : %d', $type, $supporters, $value), [], 'debug');
            }
        }
    } else {
        game_error_log(__FUNCTION__, sprintf('%s : controller_id is NULL', $type), [], 'debug');
        $value += getConfig($pdo, "noController{$type}Bonus");
    }

    // Turns / Age for locations
    if ($location_id !== null) {
        $turnMultiplier = floatval(getConfig($pdo, "base{$type}AddTurns"));
        game_error_log(__FUNCTION__, sprintf('turnMultiplier : %f', $turnMultiplier), [], 'debug');
        if ($turnMultiplier !== 0) {
            $maxTurnBonus = (int)getConfig($pdo, "maxBonus{$type}Turns");
            game_error_log(__FUNCTION__, sprintf('maxTurnBonus : %d', $maxTurnBonus), [], 'debug');
            $mechanics = getMechanics($pdo);
            $turn_number = $mechanics['turncounter'];

            $sql = "
                SELECT setup_turn
                FROM {$prefix}locations
                WHERE id = :location_id
                LIMIT 1
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':location_id' => $location_id
            ]);
            $base = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($base) {
                $setup_turn = (int)$base['setup_turn'];
                $turnDiff = max(0, $turn_number - $setup_turn);
                // round up to integer
                $bonus = ceil($turnDiff * $turnMultiplier);
                if ($maxTurnBonus > 0) {
                    $bonus = min($bonus, $maxTurnBonus);
                }
                $value += $bonus;
                game_error_log(__FUNCTION__, sprintf('%s (+turns) : %d', $type, $value), [], 'debug');
            }
        }
    }

    game_error_log(__FUNCTION__, sprintf('%s pre-rules value : %d', $type, $value), [], 'debug');
    $value = applyZoneRules($pdo, $type, $zone_id, $controller_id, $value);
    game_error_log(__FUNCTION__, sprintf('%s final value : %d', $type, $value), [], 'debug');
    return $value;
}

/**
 * Calls the calculateControllerValue function with the 'DiscoveryDiff' type
 *
 * @param PDO $pdo : database connection
 * @param int $zone_id : zone id
 * @param int|null $location_id : location id (optional)
 * @param int|null $controller_id : controller id (optional)
 *
 * @return int $value : computed discovery difficulty
 */
function calculateSecretLocationDiscoveryDiff(PDO $pdo, int $zone_id, int|null $location_id = null, int|null $controller_id = null): int
{
    return calculateControllerValue($pdo, 'DiscoveryDiff', $zone_id, $controller_id, $location_id);
}

/**
 * Calls the calculateControllerValue function with the 'Defence' type
 *
 * @param PDO $pdo : database connection
 * @param int $zone_id : zone id
 * @param int $location_id : location id
 * @param int|null $controller_id : controller id (optional)
 *
 * @return int $value : computed defence value
 */
function calculateSecretLocationDefence(PDO $pdo, int $zone_id, int $location_id, int|null $controller_id = null): int
{
    return calculateControllerValue($pdo, 'Defence', $zone_id, $controller_id, $location_id);
}

/**
 * Calls the calculateControllerValue function with the 'Attack' type
 *
 * @param PDO $pdo : database connection
 * @param int $zone_id : zone id
 * @param int|null $controller_id : controller id (optional)
 *
 * @return int $value : computed attack value
 */
function calculatecontrollerAttack(PDO $pdo, int $zone_id, int|null $controller_id = null): int
{
    return calculateControllerValue($pdo, 'Attack', $zone_id, $controller_id);
}

/**
 * Per-zone agent lists for the zone box: friendlies + folded doubles.
 *
 * Filters `$controllerWorkers` to the self-perspective rows in this zone and
 * splits them by `is_primary_controller`. Doubles render inside a `<details>`
 * fold; both sections skip individually when empty.
 *
 * @param PDO $pdo
 * @param int $controller_id          logged-in controller (self perspective)
 * @param int $zone_id
 * @param array $mechanics : must contain key 'turncounter'
 * @param array $controllerWorkers    pre-fetched getWorkersByController result; caller coalesces NULL to []
 *
 * @return string HTML — '' when both sections empty
 */
function showZoneAgents(PDO $pdo, int $controller_id, int $zone_id, array $mechanics, array $controllerWorkers): string
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, ['zone_id' => $zone_id, 'mechanics' => $mechanics, 'controllerWorkers' => $controllerWorkers], 'debug');

    $turn_number = (int)$mechanics['turncounter'];
    $friendlies = [];
    $doubles = [];
    foreach ($controllerWorkers as $w) {
        if ((int)$w['controller_id'] !== $controller_id) {
            continue;
        }
        if ((int)$w['zone_id']       !== $zone_id) {
            continue;
        }
        $action = $w['actions'][$turn_number]['action_choice'] ?? '';
        if (!in_array($action, ACTIVE_ACTIONS, true)) {
            continue;
        }
        if (!empty($w['is_primary_controller'])) {
            $friendlies[] = $w;
        } else {
            $doubles[] = $w;
        }
    }

    $out = '';
    if (!empty($friendlies)) {
        $out .= '<p><strong>Nos Agents présents :</strong></p><ul>';
        foreach ($friendlies as $w) {
            $out .= '<li>' . showWorkerShort($pdo, $w, $mechanics, false, $controller_id) . '</li>';
        }
        $out .= '</ul>';
    }
    if (!empty($doubles)) {
        $out .= '<details><summary>Nos Agents doubles</summary><ul>';
        foreach ($doubles as $w) {
            $out .= '<li>' . showWorkerShort($pdo, $w, $mechanics, false, $controller_id) . '</li>';
        }
        $out .= '</ul></details>';
    }

    $enemyListing = buildEnemyWorkerListing($pdo, $zone_id, $controller_id, $turn_number);
    $recent = $enemyListing['recent'];
    $older  = $enemyListing['older'];
    $hasRecent = !empty($recent['unaffiliated']) || !empty($recent['networks']);
    $hasOlder  = !empty($older['unaffiliated'])  || !empty($older['networks']);

    if ($hasRecent || $hasOlder) {
        $renderEnemies = function ($group) {
            $items = '';
            foreach ($group['unaffiliated'] as $w) {
                $items .= sprintf('<li>%s</li>', $w['name']);
            }
            foreach ($group['networks'] as $cid => $network) {
                $items .= sprintf(
                    '<li><strong>Réseau %d - %s</strong><ul>',
                    $cid,
                    $network['name']
                );
                foreach ($network['workers'] as $w) {
                    $items .= sprintf('<li>%s</li>', $w['name']);
                }
                $items .= '</ul></li>';
            }
            return $items;
        };

        $out .= '<p><strong>Agents ennemis repérés :</strong></p>';
        if ($hasRecent) {
            $out .= '<ul>' . $renderEnemies($recent) . '</ul>';
        }
        if ($hasOlder) {
            $out .= '<details><summary>Plus anciens</summary><ul>' . $renderEnemies($older) . '</ul></details>';
        }
    }

    return $out;
}

/**
* Displays the known or owned bases in a zone by a controller
* Allows attacking destructible bases
 *
 * @param PDO $pdo
 * @param int $controller_id
 * @param int $zone_id
 *
 * @return string $text
 */
function showcontrollerKnownSecrets(PDO $pdo, int $controller_id, int $zone_id): string
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, ['zone_id' => $zone_id], 'debug');

    $returnText = '';
    $prefix = $_SESSION['GAME_PREFIX'];
    // Locations owned by this controller in the zone. The helper gates the secret
    // and resolves the artefacts, so both stay defined in one place.
    $ownedGrouped = listControllerLinkedLocations($pdo, $controller_id, $zone_id);
    $owned_bases = $ownedGrouped[$zone_id]['locations'] ?? [];

    if (!empty($owned_bases)) {
        $returnText .= "<p><strong>Vos lieux secrets:</strong></p><ul>";
        foreach ($owned_bases as $base) {
            $returnText .= sprintf(
                "<li><b>%s</b> <em>%s</em>",
                $base['name'],
                $base['description']
            );

            if (!empty($base['artefacts'])) {
                $returnText .= "<ul>";
                foreach ($base['artefacts'] as $art) {
                    $returnText .= sprintf(
                        "<li><strong>%s</strong>: %s %s</li>",
                        $art['name'],
                        $art['description'],
                        $art['full_description']
                    );
                }
                $returnText .= "</ul>";
            }
            $returnText .= "</li>";
        }
        $returnText .= "</ul>";
    }

    // Known enemy bases in zone — exclude own (listed above as Vos lieux secrets).
    $sql = "
        SELECT l.id, l.name, l.can_be_destroyed, l.description, l.hidden_description, ckl.found_secret
        FROM {$prefix}controller_known_locations ckl
        JOIN {$prefix}locations l ON ckl.location_id = l.id
        WHERE ckl.controller_id = :controller_id
        AND l.zone_id = :zone_id
        AND (l.controller_id IS NULL OR l.controller_id != :controller_id_owner)
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':controller_id' => $controller_id,
        ':zone_id' => $zone_id,
        ':controller_id_owner' => $controller_id,
    ]);
    $known_bases = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($known_bases)) {
        $returnText .= "<p><strong>Lieux découverts :</strong></p><ul>";
        foreach ($known_bases as $base) {
            $returnText .= sprintf(
                "<li><b>%s</b> <em>%s%s</em>",
                $base['name'],
                $base['description'],
                ((int)$base['found_secret'] == 1) ? $base['hidden_description'] : ''
            );

            $locationAttackMode = getConfig($pdo, 'locationAttackMode');
            if ($base['can_be_destroyed']
                && hasBase($pdo, $controller_id)
                && in_array($locationAttackMode, ['immediate', 'endTurn'], true)
            ) {
                $returnText .= sprintf(
                    '
                    <form action="/%s/controllers/action.php" method="GET">
                        <input type="hidden" name="controller_id" value="%d">
                        <input type="hidden" name="target_location_id" value="%d">
                        <input
                            type="submit" name="attackLocation"
                            value="Mener une équipe d\'attaque sur place"
                            class="button is-danger controller-action-btn"
                        >
                    </form>',
                    $_SESSION['FOLDER'],
                    $controller_id,
                    $base['id']
                );
            }
            $returnText .= "</li>";
        }
        $returnText .= "</ul>";
    }
    return $returnText;
}

/**
 * Get all known locations for a controller, grouped by zone.
 *
 * @param PDO $gameReady
 * @param int $controllerId
 * @param bool $limitByDestroyed = false
 * @param bool $limitByReparable = false
 * @param bool $excludeOwnLocations = false
 * @param bool $excludePendingAttacks = false
 *
 * If $limitByDestroyed is true, it will only return locations that can be destroyed.
 * If false, it will return all locations.
 * @return array|null array of controllers know locations
 *  array of [zone_id]=> locations[]=> [
 *      'id' => int,
 *      'name' => string,
 *      'description' => string,
 *      'hidden_description' => string,
 *      'can_be_destroyed' => bool
 *  ]
 */
function listControllerKnownLocations(PDO $gameReady, int $controllerId, bool $limitByDestroyed = false, bool $limitByReparable = false, bool $excludeOwnLocations = false, bool $excludePendingAttacks = false): array|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controllerId : ' . $controllerId, ['limitByDestroyed' => $limitByDestroyed, 'limitByReparable' => $limitByReparable, 'excludeOwnLocations' => $excludeOwnLocations, 'excludePendingAttacks' => $excludePendingAttacks], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    $sql = sprintf(
        "
        SELECT
            z.id AS zone_id,
            z.name AS zone_name,
            z.description AS zone_description,
            l.id AS location_id,
            l.name AS location_name,
            l.description AS location_description,
            l.hidden_description AS location_hidden_description,
            ckl.found_secret AS location_found_secret,
            l.can_be_destroyed AS location_can_be_destroyed
        FROM {$prefix}controller_known_locations ckl
        JOIN {$prefix}locations l ON ckl.location_id = l.id
        JOIN {$prefix}zones z ON l.zone_id = z.id
        WHERE ckl.controller_id = :controller_id
        %s%s%s%s
        ORDER BY z.id, l.id;
    ",
        $limitByDestroyed ? " AND l.can_be_destroyed = True" : "",
        $limitByReparable ? " AND l.can_be_repaired = True" : "",
        $excludeOwnLocations ? " AND (l.controller_id IS NULL OR l.controller_id != :controller_id_owner)" : "",
        $excludePendingAttacks ? " AND NOT EXISTS (SELECT 1 FROM {$prefix}controller_location_attacks cla WHERE cla.location_id = l.id AND cla.attacker_controller_id = :cid_exclude AND cla.success IS NULL)" : ""
    );
    $stmt = $gameReady->prepare($sql);
    $params = ['controller_id' => $controllerId];
    if ($excludeOwnLocations) {
        $params['controller_id_owner'] = $controllerId;
    }
    if ($excludePendingAttacks) {
        $params['cid_exclude'] = $controllerId;
    }
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$rows) {
        return null;
    }

    // Group by zones
    $grouped = [];
    foreach ($rows as $row) {
        $zoneId = $row['zone_id'];
        if (!isset($grouped[$zoneId])) {
            $grouped[$zoneId] = [
                'name' => $row['zone_name'],
                'description' => $row['zone_description'],
                'locations' => []
            ];
        }
        $grouped[$zoneId]['locations'][] = [
            'id' => $row['location_id'],
            'name' => $row['location_name'],
            'description' => $row['location_description'],
            'hidden_description' => ((int)$row['location_found_secret'] == 1) ? $row['location_hidden_description'] : '',
            'can_be_destroyed' => $row['location_can_be_destroyed']
        ];
    }
    return $grouped;
}


/**
 * Get all known locations for a controller, grouped by zone.
 *
 * @param PDO $gameReady
 * @param int $controllerId
 * @param int|null $zoneId : restrict to one zone, so a per-zone caller does not fetch every zone
 * @return array|null array of controllers know locations
 */
function listControllerLinkedLocations(PDO $gameReady, int $controllerId, int|null $zoneId = null): array|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controllerId : ' . $controllerId, [], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    $ownerKnowsBaseSecret = (strtoupper((string) getConfig($gameReady, 'owner_knows_own_base_secret')) === 'TRUE') ? 1 : 0;
    $zoneFilter = $zoneId === null ? '' : ' AND l.zone_id = :zone_id';
    // Owning a place does not reveal its secret : a base does when configured to, anything else needs a CKL find.
    $sql = "
        SELECT
            z.id AS zone_id,
            z.name AS zone_name,
            z.description AS zone_description,
            l.id AS location_id,
            l.name AS location_name,
            l.description AS location_description,
            CASE
                WHEN (l.is_base = True AND :owner_knows_base_secret = 1) OR ckl.found_secret = True
                    THEN l.hidden_description
                ELSE ''
            END AS location_hidden_description,
            l.can_be_destroyed AS location_can_be_destroyed
        FROM {$prefix}locations l
        JOIN {$prefix}zones z ON l.zone_id = z.id
        LEFT JOIN {$prefix}controller_known_locations ckl
               ON ckl.location_id = l.id AND ckl.controller_id = :ckl_controller_id
        WHERE l.controller_id = :controller_id{$zoneFilter}
        ORDER BY z.id, l.id;
    ";
    $stmt = $gameReady->prepare($sql);
    $stmt->bindValue(':owner_knows_base_secret', $ownerKnowsBaseSecret, PDO::PARAM_INT);
    $stmt->bindValue(':ckl_controller_id', $controllerId, PDO::PARAM_INT);
    $stmt->bindValue(':controller_id', $controllerId, PDO::PARAM_INT);
    if ($zoneId !== null) {
        $stmt->bindValue(':zone_id', $zoneId, PDO::PARAM_INT);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$rows) {
        return null;
    }

    // Group by zones
    $grouped = [];
    foreach ($rows as $row) {
        $zoneId = $row['zone_id'];
        if (!isset($grouped[$zoneId])) {
            $grouped[$zoneId] = [
                'name' => $row['zone_name'],
                'description' => $row['zone_description'],
                'locations' => []
            ];
        }

        // Fetch artefacts for this location
        $artefactStmt = $gameReady->prepare("
            SELECT name, description, full_description 
            FROM {$prefix}artefacts 
            WHERE location_id = :location_id
        ");
        $artefactStmt->execute(['location_id' => $row['location_id']]);
        $artefacts = $artefactStmt->fetchAll(PDO::FETCH_ASSOC);

        $grouped[$zoneId]['locations'][] = [
            'id' => $row['location_id'],
            'name' => $row['location_name'],
            'description' => $row['location_description'] . $row['location_hidden_description'],
            'can_be_destroyed' => $row['location_can_be_destroyed'],
            'artefacts' => $artefacts // array of ['name' => ..., 'full_description' => ...]
        ];
    }
    return $grouped;
}

/**
 * Update the location
 *
 * @param PDO $pdo : database connection
 * @param array $location : location data
 * @param array $activate_json : activate json data
 *
 * @return bool : true on success (row updated), false when nothing to update or on SQL failure
 */
function updateLocation(PDO $pdo, array $location, array $activate_json): bool
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', ['location' => $location, 'activate_json' => $activate_json], 'debug');

    // Extract the update_location data
    $update_location_data = $activate_json['update_location'];

    // Start the new activate_json
    $new_activate_location = $activate_json;
    unset($new_activate_location['update_location']);

    // If the old data must be saved to json, add it to the new activate_json.
    if (($update_location_data['save_to_json'] ?? '') == "TRUE") {
        // Prepare the old location data
        $update_location = array(
            'name' => $location['name'],
            'description' => $location['description'],
            'hidden_description' => $location['hidden_description'],
            'discovery_diff' => $location['discovery_diff'],
            'can_be_destroyed' => $location['can_be_destroyed'],
            'can_be_repaired' => $location['can_be_repaired'],
            'controller_id' => $location['controller_id'],
            'is_base' => $location['is_base'],
            'save_to_json' => $update_location_data['save_to_json']
        );
        // Add the old location data to the new activate_json
        $new_activate_location['update_location'] = $update_location;
    }
    // If a activate_json is present, add it to the new activate_json
    elseif (!empty($update_location_data['future_location'])) {
        $new_activate_location['update_location'] = $update_location_data['future_location'];
    }
    // Encode the new activate_json
    $encoded_activate_json = json_encode($new_activate_location);

    // Update the location
    // Build a single UPDATE query for all relevant fields present in update_location_data
    $fields_to_update = [
        'name' => PDO::PARAM_STR,
        'description' => PDO::PARAM_STR,
        'hidden_description' => PDO::PARAM_STR,
        'discovery_diff' => PDO::PARAM_INT,
        'can_be_destroyed' => PDO::PARAM_INT,
        'can_be_repaired' => PDO::PARAM_INT,
        'controller_id' => PDO::PARAM_INT,
        'is_base' => PDO::PARAM_INT
    ];
    // Build the set clauses
    $set_clauses = [];
    $params = [':id' => $location['id']];
    // Add the fields to the set clauses
    foreach ($fields_to_update as $field => $param_type) {
        if (isset($update_location_data[$field]) && $update_location_data[$field] !== '') {
            $set_clauses[] = "$field = :$field";
            $params[":$field"] = $update_location_data[$field];
        }
    }
    // Add the activate_json to the set clauses
    $set_clauses[] = "activate_json = :activate_json";
    // Any state change resets the age and marks the location as no longer original.
    $set_clauses[] = "setup_turn = :setup_turn";
    $set_clauses[] = "is_updated_location = :is_updated_location";
    $mechanics = getMechanics($pdo);
    $setup_turn = isset($mechanics['turncounter']) ? (int)$mechanics['turncounter'] : 0;
    $isUpdated = true;
    $prefix = $_SESSION['GAME_PREFIX'];
    // Update the location
    try {
        if (!empty($set_clauses)) {
            $sql = "UPDATE {$prefix}locations SET " . implode(', ', $set_clauses) . " WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            // Bind parameters with correct types
            foreach ($fields_to_update as $field => $param_type) {
                if (array_key_exists(":$field", $params)) {
                    $stmt->bindValue(":$field", $params[":$field"], $param_type);
                }
            }
            $stmt->bindValue(':activate_json', $encoded_activate_json, PDO::PARAM_STR);
            $stmt->bindValue(':setup_turn', $setup_turn, PDO::PARAM_INT);
            $stmt->bindValue(':is_updated_location', $isUpdated, PDO::PARAM_BOOL);
            $stmt->bindParam(':id', $params[':id'], PDO::PARAM_INT);
            $stmt->execute();
            return true;
        }
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'UPDATE locations failed', ['location_id' => $location['id'] ?? null, 'error' => $e->getMessage()]);
    }
    return false;
}

/**
 * Apply zone_rules value_deltas to a computed controller value.
 * Two rule shapes discriminated by presence:
 *   - `zone_name`: single named zone, fires once if condition matches (no adjacency requirement)
 *   - `adjacent_zones: true`: iterates every zone in the porting zone's adjacent_zones, fires per match (accumulates)
 * See docs/configuration.md for the JSON format.
 *
 * @param PDO $pdo
 * @param string $type  One of 'Claim' | 'Attack' | 'Defence' | 'ZoneDefence' | 'DiscoveryDiff'.
 * @param int $zone_id
 * @param int|null $controller_id  Actor whose ownership decides rule matches.
 * @param int $value  Pre-rules value.
 *
 * @return int  Value after summing every matching rule's value_delta.
 */
function applyZoneRules(PDO $pdo, string $type, int $zone_id, int|null $controller_id, int $value): int
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with type : ' . $type, ['zone_id' => $zone_id, 'controller_id' => $controller_id], 'debug');

    if ($controller_id === null) {
        return $value;
    }
    $prefix = $_SESSION['GAME_PREFIX'];

    try {
        $stmt = $pdo->prepare("SELECT zone_rules, adjacent_zones FROM {$prefix}zones WHERE id = :zone_id LIMIT 1");
        $stmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'zone fetch failed', ['zone_id' => $zone_id, 'error' => $e->getMessage()]);
        return $value;
    }
    if (!$row || empty($row['zone_rules'])) {
        return $value;
    }

    $rules = decodeJson($row['zone_rules']);
    if (!is_array($rules)) {
        game_error_log(__FUNCTION__, 'invalid JSON in zone_rules', ['zone_id' => $zone_id]);
        return $value;
    }
    if (!isset($rules[$type]) || !is_array($rules[$type])) {
        return $value;
    }

    foreach ($rules[$type] as $rule) {
        if (!is_array($rule) || !isset($rule['condition'], $rule['value_delta'])) {
            game_error_log(__FUNCTION__, 'malformed rule (missing condition/value_delta)', ['zone_id' => $zone_id, 'type' => $type]);
            continue;
        }
        $condition = (string)$rule['condition'];
        $delta = (int)$rule['value_delta'];
        if ($condition !== 'held_by_actor' && $condition !== 'not_held_by_actor') {
            game_error_log(__FUNCTION__, 'unknown condition', ['zone_id' => $zone_id, 'condition' => $condition]);
            continue;
        }

        $isSpecific = isset($rule['zone_name']);
        $isAdjacent = (($rule['adjacent_zones'] ?? null) === true);
        if ($isSpecific && $isAdjacent) {
            game_error_log(__FUNCTION__, 'rule has both zone_name and adjacent_zones', ['zone_id' => $zone_id]);
            continue;
        }
        if (!$isSpecific && !$isAdjacent) {
            game_error_log(__FUNCTION__, 'rule has neither zone_name nor adjacent_zones', ['zone_id' => $zone_id]);
            continue;
        }

        if ($isSpecific) {
            $value += applyZoneRuleSpecific($pdo, (string)$rule['zone_name'], $condition, $delta, $controller_id, $zone_id);
        } else {
            $value += applyZoneRuleAdjacent($pdo, $row['adjacent_zones'] ?? '', $condition, $delta, $controller_id, $zone_id);
        }
    }

    return $value;
}

/**
 * Specific-zone rule: fires once if the named zone's holder matches the condition.
 * No adjacency requirement; the rule can reference any zone in the game.
 *
 * @param PDO $pdo : database connection
 * @param string $name : target zone name to look up
 * @param string $condition : 'held_by_actor' | 'not_held_by_actor'
 * @param int $delta : value_delta applied when condition matches
 * @param int $controller_id : actor whose ownership the condition tests
 * @param int $zone_id : source zone (for log context, not the lookup target)
 *
 * @return int : $delta on match, 0 otherwise
 */
function applyZoneRuleSpecific(PDO $pdo, string $name, string $condition, int $delta, int $controller_id, int $zone_id): int
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with name : ' . $name, ['condition' => $condition, 'zone_id' => $zone_id], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    try {
        $lookup = $pdo->prepare("SELECT holder_controller_id FROM {$prefix}zones WHERE name = :name LIMIT 1");
        $lookup->bindParam(':name', $name, PDO::PARAM_STR);
        $lookup->execute();
        $ref = $lookup->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'lookup failed', ['zone_id' => $zone_id, 'name' => $name, 'error' => $e->getMessage()]);
        return 0;
    }
    if (!$ref) {
        game_error_log(__FUNCTION__, 'zone_name not found', ['zone_id' => $zone_id, 'name' => $name], 'warning');
        return 0;
    }
    $isHeld = ((int)$ref['holder_controller_id'] === (int)$controller_id);
    if (($condition === 'held_by_actor' && $isHeld) || ($condition === 'not_held_by_actor' && !$isHeld)) {
        return $delta;
    }
    return 0;
}

/**
 * Iterator rule: for each zone in the porting zone's adjacent_zones list,
 * apply delta if the condition matches. Deltas accumulate across matches.
 *
 * @param PDO $pdo : database connection
 * @param string $adjacent_zones_csv : comma-separated list of zone ids
 * @param string $condition : 'held_by_actor' | 'not_held_by_actor'
 * @param int $delta : value_delta applied per matching adjacent zone
 * @param int $controller_id : actor whose ownership the condition tests
 * @param int $zone_id : source zone (for log context)
 *
 * @return int : sum of deltas for all matching adjacents (0 if none)
 */
function applyZoneRuleAdjacent(PDO $pdo, string $adjacent_zones_csv, string $condition, int $delta, int $controller_id, int $zone_id): int
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with condition : ' . $condition, ['zone_id' => $zone_id], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    $adjacentIds = [];
    foreach (explode(',', (string)$adjacent_zones_csv) as $part) {
        $part = trim($part);
        if ($part !== '') {
            $adjacentIds[] = (int)$part;
        }
    }
    if (empty($adjacentIds)) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($adjacentIds), '?'));
    try {
        $lookup = $pdo->prepare("SELECT holder_controller_id FROM {$prefix}zones WHERE id IN ($placeholders)");
        $lookup->execute($adjacentIds);
        $rows = $lookup->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'adjacent lookup failed', ['zone_id' => $zone_id, 'error' => $e->getMessage()]);
        return 0;
    }
    $total = 0;
    foreach ($rows as $r) {
        $isHeld = ((int)$r['holder_controller_id'] === (int)$controller_id);
        if (($condition === 'held_by_actor' && $isHeld) || ($condition === 'not_held_by_actor' && !$isHeld)) {
            $total += $delta;
        }
    }
    return $total;
}

/**
 * Change the banner of a zone at its holder's request, once per turn and per zone.
 * Asking for the banner already in place writes nothing and leaves the change available.
 *
 * @param PDO $pdo : database connection
 * @param int $zone_id : zone whose banner changes
 * @param int $controller_id : controller asking for the change
 * @param int|null $banner_controller_id : controller whose banner is raised, NULL for no banner
 *
 * @return string : 'changed', 'same', 'already_changed', 'not_holder' or 'error'
 */
function setZoneBanner(PDO $pdo, int $zone_id, int $controller_id, int|null $banner_controller_id): string
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with zone_id : ' . $zone_id, ['controller_id' => $controller_id, 'banner_controller_id' => $banner_controller_id], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    $result = 'error';
    try {
        $turn_number = (int) getMechanics($pdo)['turncounter'];
        $pdo->beginTransaction();
        // Locks the zone, so two requests of the same turn cannot both change it.
        $stmt = $pdo->prepare("SELECT claimer_controller_id, holder_controller_id, banner_turn FROM {$prefix}zones WHERE id = :zone_id FOR UPDATE");
        $stmt->bindValue(':zone_id', $zone_id, PDO::PARAM_INT);
        $stmt->execute();
        $zone = $stmt->fetch(PDO::FETCH_ASSOC);
        $currentBanner = empty($zone['claimer_controller_id']) ? null : (int) $zone['claimer_controller_id'];

        if (!is_array($zone) || (int) $zone['holder_controller_id'] !== $controller_id) {
            $result = 'not_holder';
        } elseif ($currentBanner === $banner_controller_id) {
            $result = 'same';
        } elseif ($zone['banner_turn'] !== null && (int) $zone['banner_turn'] >= $turn_number) {
            $result = 'already_changed';
        } else {
            $stmt = $pdo->prepare("UPDATE {$prefix}zones SET claimer_controller_id = :banner, banner_turn = :turn_number WHERE id = :zone_id");
            $stmt->bindValue(':banner', $banner_controller_id, $banner_controller_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':turn_number', $turn_number, PDO::PARAM_INT);
            $stmt->bindValue(':zone_id', $zone_id, PDO::PARAM_INT);
            $stmt->execute();
            $result = 'changed';
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        game_error_log(__FUNCTION__, 'banner change failed : ' . $e->getMessage(), ['zone_id' => $zone_id, 'controller_id' => $controller_id], 'error');
        return 'error';
    }

    game_error_log(__FUNCTION__, 'DONE', ['result' => $result], 'debug');
    return $result;
}
