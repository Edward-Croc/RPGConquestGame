<?php

/**
 * get all information for Controllers
 *  - optional by player
 *  - optional for a specific controller
 *  - optional exclusion of one controller (e.g. session-active controller for "target" selects)
 *
 * @param PDO $pdo : database connection
 * @param int|string|null $player_id : player id filter, NULL for none
 * @param int|null $controller_id : controller id filter, NULL for none
 * @param bool $hide_secret_controllers : hide secret controllers except the active session one, default: true
 * @param int|null $exclude_controller_id : drops one controller from the result (used to forbid self-target on gift selects)
 * @return array|null : array of controller rows or NULL on error
 */
function getControllers(PDO $pdo, int|string|null $player_id = null, int|null $controller_id = null, bool $hide_secret_controllers = true, int|null $exclude_controller_id = null): array|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', ['player_id' => $player_id, 'controller_id' => $controller_id, 'hide_secret_controllers' => $hide_secret_controllers, 'exclude_controller_id' => $exclude_controller_id], 'debug');

    $controllersArray = array();
    $prefix = $_SESSION['GAME_PREFIX'];

    try {
        $sql = "SELECT c.*,
            f.name AS faction_name,
            ff.name AS fake_faction_name
            FROM {$prefix}controllers c
            LEFT JOIN {$prefix}factions f ON c.faction_id = f.ID
            LEFT JOIN {$prefix}factions ff ON c.fake_faction_id = ff.ID";
        $hasWhere = false;
        if ($player_id !== null) {
            $sql .= "
                INNER JOIN {$prefix}player_controller pc ON pc.controller_id = c.id
                WHERE pc.player_id = '$player_id'";
            $hasWhere = true;
        }
        if ($controller_id !== null) {
            $sql .= sprintf(' %s c.id = \'%s\'', $hasWhere ? 'AND' : 'WHERE', $controller_id);
            $hasWhere = true;
        } elseif ($hide_secret_controllers == true) {
            $activeSessionCid = isset($_SESSION['controller']['id']) ? (int)$_SESSION['controller']['id'] : null;
            if ($activeSessionCid !== null) {
                $sql .= sprintf(' %s (c.secret_controller IS NOT True OR c.id = %d)', $hasWhere ? 'AND' : 'WHERE', $activeSessionCid);
            } else {
                $sql .= sprintf(' %s c.secret_controller IS NOT True', $hasWhere ? 'AND' : 'WHERE');
            }
            $hasWhere = true;
        }
        if ($exclude_controller_id !== null) {
            $sql .= sprintf(' %s c.id <> %d', $hasWhere ? 'AND' : 'WHERE', (int) $exclude_controller_id);
            $hasWhere = true;
        }
        $sql .= ' ORDER BY c.id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT controllers failed : ' . $e->getMessage(), ['player_id' => $player_id, 'controller_id' => $controller_id], 'error');
        return null;
    }

    // Fetch the results
    $controllers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Store controllers in the array
    foreach ($controllers as $controller) {
        $controllersArray[] = $controller;
    }

    return $controllersArray;
}

/**
 * Get the name of a controller
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : controller id
 * @return string|null : "firstname lastname" or NULL on error
 */
function getControllerName(PDO $pdo, int $controller_id): string|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, [], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    try {
        $sql = "SELECT  CONCAT(c.firstname, ' ', c.lastname) AS controller_name FROM {$prefix}controllers c WHERE c.id = :controller_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':controller_id' => $controller_id]);
        $controller = $stmt->fetch(PDO::FETCH_ASSOC);
        return $controller['controller_name'];
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT controllers failed : ' . $e->getMessage(), ['controller_id' => $controller_id], 'error');
        return null;
    }
}

/**
 * Show list of controller options for a controller select field.
 *
 * @param array|null $controllers : array of controllers ('id', 'firstname', 'lastname')
 * @param int|null $selectedID : ID of the selected controller (optional)
 * @param string $field_name : name of the select field (default: 'controller_id')
 * @param bool $addEmptySpace : add an empty option at the top of the list (default: false)
 * @param string $select_id : id attribute of the select field (default: 'controllerSelect')
 * @return string : HTML select field
 */
function showControllerSelect(array|null $controllers, int|null $selectedID = null, string $field_name = 'controller_id', bool $addEmptySpace = false, string $select_id = 'controllerSelect'): string
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with field_name : ' . $field_name, ['selectedID' => $selectedID, 'addEmptySpace' => $addEmptySpace, 'controllers_count' => is_array($controllers) ? count($controllers) : 0], 'debug');

    if (empty($controllers)) {
        return '';
    }
    $controllerOptions = '';
    if ($addEmptySpace) {
        $controllerOptions .= "<option value='null'> Personne (Sans bannière) </option>";
    }
    foreach ($controllers as $controller) {
        $controllerOptions .= sprintf(
            "<option value='%s' %s >%s %s</option>",
            $controller['id'],
            ($selectedID !== null && $controller['id'] == $selectedID) ? 'selected' : '',
            $controller['firstname'],
            $controller['lastname']
        );
    }

    // Bulma form field
    $showControllerSelect = sprintf(
        '
        <div class="control for-select">
            <div class="select is-fullwidth">
                <select id="%3$s" name="%1$s">
                    %2$s
                </select>
            </div>
        </div>',
        $field_name,
        $controllerOptions,
        $select_id
    );
    game_error_log(__FUNCTION__, 'DONE', ['showControllerSelect' => $showControllerSelect], 'debug');

    return $showControllerSelect;
}

/**
 * Reset turn_recruited_workers and turn_firstcome_workers to 0 for every controller.
 *
 * @param PDO $pdo : database connection
 * @return bool|null : true on success, NULL on error
 */
function restartTurnRecrutementCount(PDO $pdo): bool|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START', [], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    $sql = "UPDATE {$prefix}controllers SET turn_firstcome_workers=0, turn_recruited_workers=0 WHERE True";
    try {
        // Update config value in the database
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        return true;
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'UPDATE controllers failed : ' . $e->getMessage(), [], 'error');
        return null;
    }
}

/**
 * Check whether a controller may start a first-come worker draft this turn.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : controller id
 * @return bool : true if turn_firstcome_workers < config threshold
 */
function canStartFirstCome(PDO $pdo, int $controller_id): bool
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, [], 'debug');

    $controllerValues = getControllers($pdo, null, $controller_id);
    // An unreadable controller row refuses.
    if (empty($controllerValues[0])) {
        return false;
    }
    if (
        (int)$controllerValues[0]['turn_firstcome_workers'] < (int)getConfig($pdo, 'turn_firstcome_workers')
    ) {
        return true;
    }
    return false;
}

/**
 * Check whether a controller may start a recruitment action this turn.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : controller id
 * @param int $turnNumber : current turn number
 * @return bool : true if the controller has a base and remains under the recruit cap
 */
function canStartRecrutement(PDO $pdo, int $controller_id, int $turnNumber): bool
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, ['turnNumber' => $turnNumber], 'debug');

    $controllerValues = getControllers($pdo, null, $controller_id);
    $bases = hasBase($pdo, $controller_id);
    // An unreadable controller row or base list refuses.
    if (empty($controllerValues[0]) || !is_array($bases)) {
        return false;
    }

    if (
        count($bases) > 0
        &&
        ((
            ($turnNumber == 0)
            && ((int)$controllerValues[0]['turn_recruited_workers'] < (int)$controllerValues[0]['start_workers'])
        ) || (
            ((int)$turnNumber > 0)
            && ($controllerValues[0]['turn_recruited_workers'] < (int)getConfig($pdo, 'turn_recrutable_workers'))
        ))
    ) {
        return true;
    }
    return false;
}

/**
 * Return an array of all bases a controller has, or NULL on error.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : controller id
 * @return array|null : base rows joined with zone info, NULL on error
 */
function hasBase(PDO $pdo, int $controller_id): array|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, [], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];

    $sql = "SELECT l.*, z.id AS zone_id, z.name AS zone_name FROM {$prefix}locations l
        LEFT JOIN {$prefix}zones z ON l.zone_id = z.ID
        WHERE controller_id = :controller_id and is_base = True
    ";
    try {
        // Update config value in the database
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':controller_id' => $controller_id]);
        $bases = $stmt->fetchALL(PDO::FETCH_ASSOC);
        return $bases;
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT locations failed : ' . $e->getMessage(), ['controller_id' => $controller_id], 'error');
    }
    return null;
}

/**
 * Create the base for the controller in zone and return true on success.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : controller id
 * @param int $zone_id : target zone id
 * @return bool : true on success, false on any guard/insert failure
 */
function createBase(PDO $pdo, int $controller_id, int $zone_id): bool
{
    if (strtolower((string) getConfig($pdo, 'DEBUG')) == 'true') {
        $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;
    }
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, ['zone_id' => $zone_id], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];

    // Reject base builds when the acting controller cannot see the zone.
    $zoneRows = getZonesArray($pdo, null, null, $zone_id);
    $zone = $zoneRows[0] ?? null;
    if ($zone) {
        $sessionCid = isset($_SESSION['controller']['id']) ? (int)$_SESSION['controller']['id'] : null;
        $bypassVisibility = !empty($_SESSION['is_privileged']) && $sessionCid === null;
        if (!canControllerSeeZone($pdo, $zone, (int)$controller_id, $bypassVisibility)) {
            echo "Zone non accessible.<br />";
            return false;
        }
    }

    // Only a faction allowed to build may build, read before any spending.
    $controllers = getControllers($pdo, null, $controller_id);
    if (empty($controllers[0]['can_build_base'])) {
        game_error_log(__FUNCTION__, 'Base refused to a controller that cannot build one', ['controller_id' => $controller_id], 'warning');
        echo "Cette faction ne peut pas construire.<br />";
        return false;
    }

    // Refused before spending, so a replay costs nothing.
    $baseAlreadyExists = null;
    try {
        $checkSql = "SELECT COUNT(*) FROM {$prefix}locations WHERE controller_id = :controller_id AND is_base = True";
        $checkStmt = $pdo->prepare($checkSql);
        $checkStmt->bindParam(':controller_id', $controller_id, PDO::PARAM_INT);
        $checkStmt->execute();
        $baseAlreadyExists = $checkStmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT locations failed : ' . $e->getMessage(), ['controller_id' => $controller_id], 'warning');
    }
    // Closed on failure : an unverifiable state must never authorise a spend.
    if ($baseAlreadyExists === null) {
        echo "Vérification impossible, réessayez.<br />";
        return false;
    }
    if ($baseAlreadyExists) {
        game_error_log(__FUNCTION__, 'Base already exists for this controller', ['controller_id' => $controller_id], 'debug');
        echo sprintf('Votre %s existe déjà.<br />', htmlspecialchars(getLocationTypeNames($pdo)[0][1]));
        return false;
    }

    if (!spendRessourcesToBuildBase($pdo, $controller_id)) {
        echo "Stock insuffisant ou modifié.<br />";
        return false;
    }

    $controller_name = $controllers[0]['firstname']. ' '. $controllers[0]['lastname'];
    game_error_log(__FUNCTION__, 'controller_name : ' . $controller_name, [], 'debug');

    $discovery_diff = calculateSecretLocationDiscoveryDiff($pdo, $zone_id, null, $controller_id);

    $timeValue = getConfig($pdo, 'timeValue');
    game_error_log(__FUNCTION__, 'timeValue : ' . var_export($timeValue, true), [], 'debug');

    $baseName = formatConfigText(
        'texteNameBase',
        getConfig($pdo, 'texteNameBase'),
        $controllers[0]['fake_faction_name']
    );

    $description = formatConfigText(
        'texteDescriptionBase',
        getConfig($pdo, 'texteDescriptionBase'),
        $controller_name,
        $controllers[0]['fake_faction_name'],
        strtolower($timeValue),
        getConfig($pdo, 'controllerNameDenominatorOf')
    );
    $hidden_description = '';
    if ($controllers[0]['faction_id'] != $controllers[0]['fake_faction_id']) {
        $hidden_description = formatConfigText(
            'texteHiddenFactionBase',
            getConfig($pdo, 'texteHiddenFactionBase'),
            $controllers[0]['fake_faction_name'],
            $controllers[0]['faction_name']
        );
    }

    $mechanics = getMechanics($pdo);
    $turn_number = isset($mechanics['turncounter']) ? (int)$mechanics['turncounter'] : 0;
    // A new base carries the tag of the first locationTypeNames pair.
    $locationTypes = json_encode([getLocationTypeNames($pdo)[0][0]]);

    $sql = "INSERT INTO {$prefix}locations (zone_id, name, description, hidden_description, controller_id, discovery_diff, setup_turn, can_be_destroyed, is_base, location_types) VALUES
        (:zone_id, :baseName, :description, :hidden_description, :controller_id, :discovery_diff, :setup_turn, True, True, :location_types)";
    try {
        // Update config value in the database
        $stmt = $pdo->prepare($sql);

        $stmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
        $stmt->bindParam(':baseName', $baseName, PDO::PARAM_STR);
        $stmt->bindParam(':description', $description, PDO::PARAM_STR);
        $stmt->bindParam(':hidden_description', $hidden_description, PDO::PARAM_STR);
        $stmt->bindParam(':controller_id', $controller_id, PDO::PARAM_INT);
        $stmt->bindParam(':discovery_diff', $discovery_diff, PDO::PARAM_INT);
        $stmt->bindParam(':setup_turn', $turn_number, PDO::PARAM_INT);
        $stmt->bindParam(':location_types', $locationTypes, PDO::PARAM_STR);
        $stmt->execute();
        $base_id = (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'INSERT locations failed : ' . $e->getMessage(), ['controller_id' => $controller_id, 'zone_id' => $zone_id], 'error');
        return false;
    }

    // Owner must know own base — CKL-joined panels otherwise hide it.
    $ownerKnowsSecret = (strtoupper((string)getConfig($pdo, 'owner_knows_own_base_secret')) === 'TRUE');
    addLocationToCKL($pdo, $controller_id, $base_id, $turn_number, $ownerKnowsSecret);

    return true;
}

/**
 * Free every agent whose queued location action targeted a base that just moved.
 *
 * @param PDO $pdo : database connection
 * @param int $base_id : id of the base that moved
 * @param int $turn_number : current turn number
 *
 * @return int : how many agents were freed
 */
function releaseAgentsTargetingMovedBase(PDO $pdo, int $base_id, int $turn_number): int
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with base_id : ' . $base_id, ['turn_number' => $turn_number], 'debug');

    $byLocation = getLocationActionsByLocation($pdo, $turn_number);
    if ($byLocation === null) {
        return 0;
    }
    // Delegate to resetWorkersTargetingLocation, which skips agents already dead or captured.
    $freed = resetWorkersTargetingLocation($pdo, $byLocation[$base_id] ?? array(), $turn_number);

    game_error_log(__FUNCTION__, 'DONE', ['base_id' => $base_id, 'freed' => $freed], 'debug');

    return $freed;
}

/**
 * Move the controller base to the new zone.
 *
 * @param PDO $pdo : database connection
 * @param int $base_id : base (location) id
 * @param int $zone_id : target zone id
 * @param int $controller_id : owning controller id
 * @return bool : true on success, false when the base is already there or on cost/update failure
 */
function moveBase(PDO $pdo, int $base_id, int $zone_id, int $controller_id): bool
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with base_id : ' . $base_id, ['zone_id' => $zone_id, 'controller_id' => $controller_id], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];

    // Refused before spending, so a replay costs nothing.
    $baseAlreadyThere = null;
    try {
        $checkSql = "SELECT COUNT(*) FROM {$prefix}locations WHERE id = :base_id AND zone_id = :zone_id";
        $checkStmt = $pdo->prepare($checkSql);
        $checkStmt->bindParam(':base_id', $base_id, PDO::PARAM_INT);
        $checkStmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
        $checkStmt->execute();
        $baseAlreadyThere = $checkStmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT locations failed : ' . $e->getMessage(), ['base_id' => $base_id, 'zone_id' => $zone_id], 'warning');
    }
    // Closed on failure : an unverifiable state must never authorise a spend.
    if ($baseAlreadyThere === null) {
        echo "Vérification impossible, réessayez.<br />";
        return false;
    }
    if ($baseAlreadyThere) {
        game_error_log(__FUNCTION__, 'Base already in requested zone', ['base_id' => $base_id, 'zone_id' => $zone_id], 'debug');
        echo sprintf('Votre %s est déjà dans ce %s.<br />', htmlspecialchars(getLocationTypeNames($pdo)[0][1]), htmlspecialchars((string) getConfig($pdo, 'textForZoneType')));
        return false;
    }

    if (!spendRessourcesToMoveBase($pdo, $controller_id)) {
        game_error_log(__FUNCTION__, 'moveBase aborted : spendRessourcesToMoveBase returned false', ['base_id' => $base_id, 'zone_id' => $zone_id], 'warning');
        echo "Stock insuffisant ou modifié.<br />";
        return false;
    }

    // update locations set zone_id where base_id = "%s";
    $sql = "UPDATE {$prefix}locations SET zone_id = :zone_id, setup_turn = (SELECT turncounter FROM {$prefix}mechanics LIMIT 1) WHERE id = :base_id";
    try {
        // Update config value in the database
        $stmt = $pdo->prepare($sql);

        $stmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
        $stmt->bindParam(':base_id', $base_id, PDO::PARAM_INT);
        $stmt->execute();

        // Delete controller knowledge of the location
        $deleteSQL = "DELETE FROM {$prefix}controller_known_locations WHERE location_id = :base_id";
        $deleteStmt = $pdo->prepare($deleteSQL);
        $deleteStmt->bindParam(':base_id', $base_id, PDO::PARAM_INT);
        $deleteStmt->execute();
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'UPDATE locations SET zone_id failed : ' . $e->getMessage(), ['base_id' => $base_id, 'zone_id' => $zone_id], 'error');
        return false;
    }

    $mechanics = getMechanics($pdo);
    $turn_number = isset($mechanics['turncounter']) ? (int)$mechanics['turncounter'] : 0;

    // Released only once the move is committed, so the queue survives a failed UPDATE.
    releaseAgentsTargetingMovedBase($pdo, (int)$base_id, $turn_number);

    // Cancel any in-flight end-turn attacks targeting this base.
    try {
        $sel = $pdo->prepare("SELECT id, location_id, location_name, attacker_controller_id
            FROM {$prefix}controller_location_attacks
            WHERE location_id = :base_id AND queued_turn = :turn AND success IS NULL");
        $sel->bindParam(':base_id', $base_id, PDO::PARAM_INT);
        $sel->bindParam(':turn', $turn_number, PDO::PARAM_INT);
        $sel->execute();
        $inFlight = $sel->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT in-flight attacks failed : ' . $e->getMessage(), ['base_id' => $base_id, 'turn_number' => $turn_number], 'warning');
        $inFlight = [];
    }
    foreach ($inFlight as $row) {
        failQueuedLocationAttack($pdo, $row, $turn_number, 'moved');
    }

    // Re-seed the owner's CKL row at the new location.
    $ownerKnowsSecret = (strtoupper((string)getConfig($pdo, 'owner_knows_own_base_secret')) === 'TRUE');
    addLocationToCKL($pdo, $controller_id, $base_id, $turn_number, $ownerKnowsSecret);

    return true;
}

/**
 * Render the select options for bases known and attackable by a controller.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : attacking controller id
 * @return string|null : HTML select field or NULL if no attackable location
 */
function showAttackableControllerKnownLocations(PDO $pdo, int $controller_id): string|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, [], 'debug');

    // Exclude own — controller cannot attack own base.
    $excludePending = in_array(getConfig($pdo, 'locationAttackMode'), ['endTurn'], true);
    $locations = listControllerKnownLocations($pdo, $controller_id, true, false, true, $excludePending);
    if (empty($locations)) {
        return null;
    }

    $options = '';
    foreach ($locations as $zone) {
        foreach ($zone['locations'] as $loc) {
            $options .= sprintf(
                '<option value="%d">%s (%s)</option>',
                (int)$loc['id'],
                $loc['name'],
                $zone['name']
            );
        }
    }

    return sprintf('
            <div class="control for-select">
                <div class="select is-fullwidth">
                    <select id="attackLocationSelect" name="target_location_id">
                        <option value="">Sélectionner un lieu</option>
                        %s
                    </select>
                </div>
            </div>
    ', $options);
}

/**
 * Render the select options for bases known and repairable by a controller.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : owning controller id
 * @return string|null : HTML select field or NULL if no repairable location
 */
function showRepairableControllerKnownLocations(PDO $pdo, int $controller_id): string|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, [], 'debug');

    $locations = listControllerKnownLocations($pdo, $controller_id, false, true);
    if (empty($locations)) {
        return null;
    }

    $options = '';
    foreach ($locations as $zone) {
        foreach ($zone['locations'] as $loc) {
            $options .= sprintf(
                '<option value="%d">%s (%s)</option>',
                (int)$loc['id'],
                $loc['name'],
                $zone['name']
            );
        }
    }

    return sprintf('
            <div class="control for-select">
                <div class="select is-fullwidth">
                    <select id="repairLocationSelect" name="target_location_id">
                        <option value="">Sélectionner un lieu à réparer</option>
                        %s
                    </select>
                </div>
            </div>
    ', $options);
}

/**
 * Attack a target location (immediate or queued at end of turn).
 *
 * @param PDO $pdo : database connection
 * @param int|null $controller_id : attacking controller id (NULL when the caller received no _GET param)
 * @param int|null $target_location_id : target location id (NULL when the caller received no _GET param)
 * @return array|null : outcome ['success', 'message', ...], or NULL on SELECT failure
 */
function attackLocation(PDO $pdo, int|null $controller_id, int|null $target_location_id): array|null
{
    if (strtolower((string) getConfig($pdo, 'DEBUG')) == 'true') {
        $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;
    }
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, ['target_location_id' => $target_location_id], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];

    $mode = getConfig($pdo, 'locationAttackMode');
    if (!in_array($mode, ['immediate', 'endTurn'], true)) {
        return array('success' => false, 'message' => 'Action indisponible.');
    }

    $mechanics = getMechanics($pdo);
    $turn_number = $mechanics['turncounter'];

    try {
        $sql = "SELECT l.*, z.id AS zone_id, z.name AS zone_name FROM {$prefix}locations l
            JOIN {$prefix}zones z ON l.zone_id = z.id
            WHERE l.id = :id
            LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $target_location_id]);
        $location = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT location failed : ' . $e->getMessage(), ['target_location_id' => $target_location_id], 'error');
        return null;
    }
    if (empty($location)) {
        return array('success' => false, 'message' => 'Lieu introuvable.');
    }

    $zone_id = $location[0]['zone_id'];
    game_error_log(__FUNCTION__, 'SELECT * FROM locations', ['location' => $location], 'debug');
    $controllerAttack = calculatecontrollerAttack($pdo, $zone_id, $controller_id);
    game_error_log(__FUNCTION__, 'controllerAttack : ' . var_export($controllerAttack, true), [], 'debug');
    $locationDefence = calculateSecretLocationDefence($pdo, $zone_id, $target_location_id, $location[0]['controller_id']);
    game_error_log(__FUNCTION__, 'locationDefence : ' . var_export($locationDefence, true), [], 'debug');

    if ($mode === 'endTurn') {
        try {
            // INSERT WHERE NOT EXISTS: dedupe (attacker, location, turn) at the backend.
            $insertSql = "INSERT INTO {$prefix}controller_location_attacks
                (location_id, location_name, attacker_controller_id, queued_turn, defence_val_snapshot)
                SELECT :location_id, :location_name, :attacker, :turn, :defence
                WHERE NOT EXISTS (
                    SELECT 1 FROM {$prefix}controller_location_attacks
                    WHERE attacker_controller_id = :attacker_check
                      AND location_id = :location_check
                      AND queued_turn = :turn_check
                )";
            $stmt = $pdo->prepare($insertSql);
            $stmt->bindParam(':location_id', $target_location_id, PDO::PARAM_INT);
            $stmt->bindParam(':location_check', $target_location_id, PDO::PARAM_INT);
            $stmt->bindParam(':location_name', $location[0]['name'], PDO::PARAM_STR);
            $stmt->bindParam(':attacker', $controller_id, PDO::PARAM_INT);
            $stmt->bindParam(':attacker_check', $controller_id, PDO::PARAM_INT);
            $stmt->bindParam(':turn', $turn_number, PDO::PARAM_INT);
            $stmt->bindParam(':turn_check', $turn_number, PDO::PARAM_INT);
            $stmt->bindParam(':defence', $locationDefence, PDO::PARAM_INT);
            $stmt->execute();
            if ($stmt->rowCount() === 0) {
                return array('success' => false, 'queued' => false, 'message' => 'Attaque déjà planifiée ce tour.');
            }
        } catch (PDOException $e) {
            game_error_log(__FUNCTION__, 'INSERT controller_location_attacks failed : ' . $e->getMessage(), ['target_location_id' => $target_location_id, 'controller_id' => $controller_id, 'turn_number' => $turn_number], 'error');
            return array('success' => false, 'message' => 'Error : Queue Failed');
        }
        return array(
            'success' => true,
            'queued'  => true,
            'message' => sprintf('Attaque planifiée contre %s. Résolution en fin de tour.', $location[0]['name'])
        );
    }

    return resolveControllerLocationAttackEffects($pdo, $location[0], $controller_id, $turn_number, $controllerAttack, $locationDefence);
}

/**
 * Resolve the effects of a location attack (destruction, capture, logs, agent reports).
 *
 * @param PDO $pdo : database connection
 * @param array $location : target location row (must include 'id', 'zone_id', 'controller_id', 'name', 'activate_json', 'zone_name')
 * @param int $controller_id : attacking controller id
 * @param int $turn_number : current turn
 * @param int $controllerAttack : resolved attack value
 * @param int $locationDefence : resolved defence value
 * @return array|null : ['success', 'message'], or NULL on DELETE failure
 */
function resolveControllerLocationAttackEffects(PDO $pdo, array $location, int $controller_id, int $turn_number, int $controllerAttack, int $locationDefence): array|null
{
    if (strtolower((string) getConfig($pdo, 'DEBUG')) == 'true') {
        $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;
    }
    game_error_log(__FUNCTION__, 'START with target_location_id : ' . ($location['id'] ?? ''), ['controller_id' => $controller_id, 'turn_number' => $turn_number, 'controllerAttack' => $controllerAttack, 'locationDefence' => $locationDefence, 'location' => $location], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    $return = array('success' => false, 'message' => '');
    $targetResultText = '';

    $zone_id = $location['zone_id'];
    $target_location_id = $location['id'];
    $attackLocationDiff = getConfig($pdo, 'attackLocationDiff');
    game_error_log(__FUNCTION__, 'attackLocationDiff : ' . var_export($attackLocationDiff, true), [], 'debug');

    if (($controllerAttack - $locationDefence) >= $attackLocationDiff) {
        $return['success'] = true;
        $destroy = true;

        // %2$s carries the whole assailant clause, so both attack modes share one template.
        $attackerClause = sprintf('des agents du réseau %s', $controller_id);
        $locationAttackSuccessTextsArray = decodeJson(getConfig($pdo, 'textLocationAssaultOwnerSuccess'));
        if (json_last_error() !== JSON_ERROR_NONE) {
            game_error_log(__FUNCTION__, 'JSON decoding error : ' . json_last_error_msg(), ['config_key' => 'textLocationAssaultOwnerSuccess'], 'warning');
            $locationAttackSuccessTextsArray = array("Notre %1$s a été attaqué.e, par %2$s. Ils ont franchi les portes avec succès.");
        }
        $targetResultText .= formatConfigText(
            'textLocationAssaultOwnerSuccess',
            $locationAttackSuccessTextsArray[array_rand($locationAttackSuccessTextsArray)],
            $location['name'],
            $attackerClause
        );

        // Do actions depending on JSON for location
        if (!empty($location['activate_json'])) {
            $activate_json = decodeJson($location['activate_json']);
            if (json_last_error() !== JSON_ERROR_NONE) {
                game_error_log(__FUNCTION__, 'JSON decoding error : ' . json_last_error_msg(), ['location_id' => $target_location_id, 'activate_json' => $location['activate_json']], 'warning');
                $activate_json = array();
            }
            $textSuccessKey = 'textLocationDestroyed';
            if (!empty($activate_json['indestructible']) && $activate_json['indestructible'] == "TRUE") {
                $destroy = false;
                $textSuccessKey = 'textLocationPillaged';
            }
            // update_location => Update existing location from name, description, discovery_diff, can_be_destroyed, can_be_repaired, controller_id, is_base,save_to_json
            if (!empty($activate_json['update_location'])) {
                $destroy = false;
                // Update the location
                updateLocation($pdo, $location, $activate_json);
            }
            $return['message'] .= formatConfigText($textSuccessKey, getConfig($pdo, $textSuccessKey), $location['name']);
        } else {
            $return['message'] .= formatConfigText(
                'textLocationDestroyed',
                getConfig($pdo, 'textLocationDestroyed'),
                $location['name']
            );
        }

        $captureResult = captureLocationsArtefacts($pdo, $target_location_id, $controller_id);
        $return['message'] .= $captureResult['message'];
        // IF location is destroyed and captureResult is success
        if ($destroy && $captureResult['success']) {
            // Delete elements from players and location tables. The
            // controller_location_attacks FK uses ON DELETE SET NULL so
            // resolved queue rows survive with their stored location_name.
            try {
                $sql = "DELETE FROM {$prefix}controller_known_locations WHERE location_id = :id";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':id' => $target_location_id]);
                $sql = "DELETE FROM {$prefix}locations WHERE id = :id";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':id' => $target_location_id]);
            } catch (PDOException $e) {
                game_error_log(__FUNCTION__, 'DELETE location failed : ' . $e->getMessage(), ['target_location_id' => $target_location_id], 'error');
                return null;
            }
            $targetResultText .= ' Tout a été détruit.';
        }
    } else {
        $attackerClause = sprintf('des agents du réseau %s', $controller_id);
        $locationAttackFailTextsArray = decodeJson(getConfig($pdo, 'textLocationAssaultOwnerFail'));
        if (json_last_error() !== JSON_ERROR_NONE) {
            game_error_log(__FUNCTION__, 'JSON decoding error : ' . json_last_error_msg(), ['config_key' => 'textLocationAssaultOwnerFail'], 'warning');
            $locationAttackFailTextsArray = array("Notre %1$s a été attaqué.e, par %2$s. Heureusement, ils ne semblent pas avoir atteint leur objectif.");
        }
        $targetResultText .= formatConfigText(
            'textLocationAssaultOwnerFail',
            $locationAttackFailTextsArray[array_rand($locationAttackFailTextsArray)],
            $location['name'],
            $attackerClause
        );
        $return['message'] = formatConfigText(
            'textLocationNotDestroyed',
            getConfig($pdo, 'textLocationNotDestroyed'),
            $location['name']
        );
    }

    if (!logLocationAttack(
        $pdo,
        (string) $location['name'],
        (int) $turn_number,
        (bool) $return['success'],
        (int) $controller_id,
        (!empty($location['controller_id'])) ? (int) $location['controller_id'] : null,
        (string) $return['message'],
        $targetResultText,
        (int) $controllerAttack,
        (int) $locationDefence
    )) {
        game_error_log(__FUNCTION__, 'logLocationAttack failed', ['target_location_id' => $target_location_id, 'controller_id' => $controller_id, 'turn_number' => $turn_number], 'error');
        return array('success' => false, 'message' => 'Error : Resultat Save Failed');
    }

    // Add attack/defence participation to life_report of workers of the controllers in the locations zone
    $defenseText = '';
    if ($location['controller_id']) {
        $defenseText = sprintf(' défendu par le réseau %s', $location['controller_id']);
    }
    $locationAttackAgentReportKey = $return['success'] ? 'textLocationAssaultAgentSuccess' : 'textLocationAssaultAgentFail';
    $locationAttackAgentReportArray = decodeJson(getConfig($pdo, $locationAttackAgentReportKey));
    if (json_last_error() !== JSON_ERROR_NONE) {
        game_error_log(__FUNCTION__, 'JSON decoding error : ' . json_last_error_msg(), ['config_key' => 'textLocationAssaultAgent*'], 'warning');
        $locationAttackAgentReportArray = array("Attaque du lieu %s dans %s %s.<br/>");
    }

    $active_actions = "'".implode("','", ACTIVE_ACTIONS)."'";
    $sqlWorkerForZoneAndController = sprintf(
        "SELECT w.id
        FROM {$prefix}workers w
        JOIN {$prefix}controller_worker cw ON cw.worker_id = w.id
        JOIN {$prefix}worker_actions wa ON wa.worker_id = w.id AND wa.turn_number = :turn_number
        WHERE cw.controller_id = :controller_id
            AND w.zone_id = :zone_id
            AND wa.action_choice IN (%s)
            AND cw.is_primary_controller = %s",
        $active_actions,
        ($_SESSION['DBTYPE'] == 'mysql') ? 1 : 'true'
    );
    $stmt = $pdo->prepare($sqlWorkerForZoneAndController);
    $stmt->bindParam(':turn_number', $turn_number, PDO::PARAM_INT);
    $stmt->bindParam(':controller_id', $controller_id, PDO::PARAM_INT);
    $stmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
    $stmt->execute();
    $workerIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($workerIds as $workerId) {
        $report = formatConfigText(
            $locationAttackAgentReportKey,
            $locationAttackAgentReportArray[array_rand($locationAttackAgentReportArray)],
            $location['name'],
            $location['zone_name'],
            $defenseText
        );
        updateWorkerAction($pdo, $workerId, $turn_number, null, ['life_report' => $report]);
    }
    if ($location['controller_id']) {
        $locationDefenceAgentReportKey = $return['success'] ? 'textLocationDefenceAgentFail' : 'textLocationDefenceAgentSuccess';
        $locationDefenceAgentReportArray = decodeJson(getConfig($pdo, $locationDefenceAgentReportKey));
        if (json_last_error() !== JSON_ERROR_NONE) {
            game_error_log(__FUNCTION__, 'JSON decoding error : ' . json_last_error_msg(), ['config_key' => 'textLocationDefenceAgent*'], 'warning');
            $locationDefenceAgentReportArray = array('Défense du lieu %s dans %s contre les agent du réseau %s.<br/>');
        }

        $stmt = $pdo->prepare($sqlWorkerForZoneAndController);
        $stmt->bindParam(':turn_number', $turn_number, PDO::PARAM_INT);
        $stmt->bindParam(':controller_id', $location['controller_id'], PDO::PARAM_INT);
        $stmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
        $stmt->execute();
        $workerIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($workerIds as $workerId) {
            $report = formatConfigText(
                $locationDefenceAgentReportKey,
                $locationDefenceAgentReportArray[array_rand($locationDefenceAgentReportArray)],
                $location['name'],
                $location['zone_name'],
                $controller_id
            );
            updateWorkerAction($pdo, $workerId, $turn_number, null, ['life_report' => $report]);
        }
    }

    return $return;
}

/**
 * Move all artefacts from a captured location to the capturing controller's safest holding.
 *
 * The destination is the controller's own destructible location with the highest
 * discovery_diff. A ruined stronghold — swapped to can_be_destroyed = 0 — is therefore
 * no longer a valid destination, and a controller owning none at all captures nothing.
 *
 * @param PDO $pdo : database connection
 * @param int $location_id : source (captured) location id
 * @param int $controller_id : capturing controller id
 * @return array : ['success' => bool, 'message' => string, 'count' => int artefacts moved]
 */
function captureLocationsArtefacts(PDO $pdo, int $location_id, int $controller_id): array
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with location_id : ' . $location_id, ['controller_id' => $controller_id], 'debug');

    $return = array('success' => true, 'message' => '', 'count' => 0);
    $prefix = $_SESSION['GAME_PREFIX'];

    // Step 1: Get the safest holding of the controller — a ruined stronghold no longer stores anything
    $stmt = $pdo->prepare("SELECT id FROM {$prefix}locations
        WHERE controller_id = ? AND can_be_destroyed = TRUE
        ORDER BY discovery_diff DESC, id ASC LIMIT 1");
    $stmt->execute([$controller_id]);
    $baseLocation = $stmt->fetchColumn();

    if (!$baseLocation) {
        $return['message'] = " Nous n'avons pas de forteresse pour ramener des prisonniers.";
        $return['success'] = false;
        return $return;
    }

    // Step 2: Move artefacts from captured location to base
    $stmt = $pdo->prepare("UPDATE {$prefix}artefacts SET location_id = ? WHERE location_id = ?");
    $stmt->execute([$baseLocation, $location_id]);

    // Step 3: Count how many artefacts moved — drives the location_attack_logs credit
    $count = $stmt->rowCount();
    $return['count'] = $count;

    if ($count > 0) {
        $return['message'] = " Nous avons ramené des prisonniers du raid.";
        return $return;
    }
    return $return;
}

/**
 * Read a single CKE row for (controller, worker). Caller compares prior state (zone_id + level flags) before calling addWorkerToCKE.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : observing controller id
 * @param int $worker_id : discovered worker id
 * @return array|null : associative row, or NULL if no CKE entry exists / on error
 */
function getCKEEntry(PDO $pdo, int $controller_id, int $worker_id): array|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, ['worker_id' => $worker_id], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    try {
        $sql = "SELECT * FROM {$prefix}controllers_known_enemies
            WHERE controller_id = :controller_id
              AND discovered_worker_id = :worker_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':controller_id' => $controller_id,
            ':worker_id' => $worker_id
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT controllers_known_enemies failed : ' . $e->getMessage(), ['controller_id' => $controller_id, 'worker_id' => $worker_id], 'error');
        return null;
    }
    return $row ?: null;
}

/**
 * Upsert a CKE row for (searcher, worker). Only fills discovered_* columns when the caller passes them truthy.
 *
 * last_discovery_turn only ever moves forward : a caller passing an older turn than the
 * one already stored leaves it untouched, so a stale source cannot age known intel.
 *
 * @param PDO $pdo : database connection
 * @param int $searcher_controller_id : observing controller id
 * @param int $found_worker_id : discovered worker id
 * @param int $turn_number : turn of discovery
 * @param int $zone_id : zone id of the sighting
 * @param int|null $discovered_controller_id : monotonic — only persisted if truthy
 * @param string|null $discovered_controller_name : monotonic — only persisted if truthy
 * @param bool $discovered_powers : monotonic — DIFF1 flag (disciplines/transformations/hobby revealed); only persisted if truthy
 * @return int|string|null : existing/inserted row id (string from lastInsertId), or NULL when the worker is already controlled or on hard-fail
 */
function addWorkerToCKE(
    PDO $pdo,
    int $searcher_controller_id,
    int $found_worker_id,
    int $turn_number,
    int $zone_id,
    int|null $discovered_controller_id = null,
    string|null $discovered_controller_name = null,
    bool $discovered_powers = false
): int|string|null {
    if (strtolower((string) getConfig($pdo, 'DEBUG')) == 'true') {
        $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;
    }
    game_error_log(__FUNCTION__, 'START with searcher_controller_id : ' . $searcher_controller_id, ['found_worker_id' => $found_worker_id, 'turn_number' => $turn_number, 'zone_id' => $zone_id, 'discovered_controller_id' => $discovered_controller_id, 'discovered_controller_name' => $discovered_controller_name, 'discovered_powers' => $discovered_powers], 'debug');

    $cke_existing_record_id = null;
    $count = 0;

    $prefix = $_SESSION['GAME_PREFIX'];

    try {
        // Only add information to controllers_known_enemies if the worker is not controlled by the target controller
        $sql = "SELECT COUNT(*) AS count FROM {$prefix}controller_worker WHERE controller_id = :searcher_controller_id AND worker_id = :found_worker_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':searcher_controller_id' => $searcher_controller_id,
            ':found_worker_id' => $found_worker_id
        ]);
        $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'COUNT(*) FROM controller_worker failed : ' . $e->getMessage(), ['searcher_controller_id' => $searcher_controller_id, 'found_worker_id' => $found_worker_id], 'warning');
    }
    if ($count == 1) {
        game_error_log(__FUNCTION__, 'Worker is already controlled by the target controller', ['searcher_controller_id' => $searcher_controller_id, 'found_worker_id' => $found_worker_id], 'debug');
        return null;
    }

    try {
        // Search for the existing controller-Worker combo
        $sql = "SELECT id FROM {$prefix}controllers_known_enemies
            WHERE controller_id = :searcher_controller_id
                AND discovered_worker_id = :found_worker_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':searcher_controller_id' => $searcher_controller_id,
            ':found_worker_id' => $found_worker_id
        ]);
        $existingRecord = $stmt->fetch(PDO::FETCH_ASSOC);
        game_error_log(__FUNCTION__, 'existingRecord lookup', ['existingRecord' => $existingRecord], 'debug');
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT id FROM controllers_known_enemies failed : ' . $e->getMessage(), ['searcher_controller_id' => $searcher_controller_id, 'found_worker_id' => $found_worker_id], 'error');
        return null;
    }

    if (!empty($existingRecord)) {
        try {
            $cke_existing_record_id = $existingRecord['id'];
            // Update if record exists
            $sql = sprintf(
                "UPDATE {$prefix}controllers_known_enemies
                SET zone_id = :zone_id,
                    last_discovery_turn = GREATEST(last_discovery_turn, :turn_number)
                %s %s %s
                WHERE id = :id",
                $discovered_controller_id ? ", discovered_controller_id = :discovered_controller_id" : "",
                $discovered_controller_name ? ", discovered_controller_name = :discovered_controller_name" : "",
                $discovered_powers ? ", discovered_powers = :discovered_powers" : ""
            );
            game_error_log(__FUNCTION__, 'UPDATE existingRecord', ['existingRecord' => $existingRecord, 'sql' => $sql], 'debug');
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
            $stmt->bindParam(':turn_number', $turn_number, PDO::PARAM_INT);
            $stmt->bindParam(':id', $existingRecord['id'], PDO::PARAM_INT);
            if ($discovered_controller_id) {
                $stmt->bindParam(':discovered_controller_id', $discovered_controller_id, PDO::PARAM_INT);
            }
            if ($discovered_controller_name) {
                $stmt->bindParam(':discovered_controller_name', $discovered_controller_name, PDO::PARAM_STR);
            }
            if ($discovered_powers) {
                $stmt->bindParam(':discovered_powers', $discovered_powers, PDO::PARAM_BOOL);
            }
            $stmt->execute();
        } catch (PDOException $e) {
            game_error_log(__FUNCTION__, 'UPDATE controllers_known_enemies failed : ' . $e->getMessage(), ['id' => $existingRecord['id'] ?? null, 'searcher_controller_id' => $searcher_controller_id, 'found_worker_id' => $found_worker_id], 'warning');
        }
    } else {
        try {
            // Insert if record doesn't exist
            $sql = "INSERT INTO {$prefix}controllers_known_enemies
                (controller_id, discovered_worker_id, first_discovery_turn, last_discovery_turn, zone_id, discovered_controller_id, discovered_controller_name, discovered_powers)
                VALUES (:searcher_controller_id, :found_worker_id, :turn_number, :turn_number, :zone_id, :discovered_controller_id, :discovered_controller_name, :discovered_powers)";
            game_error_log(__FUNCTION__, 'INSERT sql', ['sql' => $sql], 'debug');
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':searcher_controller_id', $searcher_controller_id, PDO::PARAM_INT);
            $stmt->bindParam(':found_worker_id', $found_worker_id, PDO::PARAM_INT);
            $stmt->bindParam(':turn_number', $turn_number, PDO::PARAM_INT);
            $stmt->bindParam(':zone_id', $zone_id, PDO::PARAM_INT);
            $stmt->bindParam(':discovered_controller_id', $discovered_controller_id, PDO::PARAM_INT);
            $stmt->bindParam(':discovered_controller_name', $discovered_controller_name, PDO::PARAM_STR);
            $stmt->bindParam(':discovered_powers', $discovered_powers, PDO::PARAM_BOOL);
            $stmt->execute();
            $cke_existing_record_id = $pdo->lastInsertId();
        } catch (PDOException $e) {
            game_error_log(__FUNCTION__, 'INSERT INTO controllers_known_enemies failed : ' . $e->getMessage(), ['searcher_controller_id' => $searcher_controller_id, 'found_worker_id' => $found_worker_id, 'turn_number' => $turn_number, 'zone_id' => $zone_id], 'warning');
        }
    }
    return $cke_existing_record_id;
}

/**
 * Read a single CKL row for (controller, location). Caller compares prior state (found_secret) before calling addLocationToCKL.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : observing controller id
 * @param int $location_id : known location id
 * @return array|null : associative row, or NULL if no CKL entry exists / on error
 */
function getCKLEntry(PDO $pdo, int $controller_id, int $location_id): array|null
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, ['location_id' => $location_id], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    try {
        $sql = "SELECT * FROM {$prefix}controller_known_locations
            WHERE controller_id = :controller_id
              AND location_id = :location_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':controller_id' => $controller_id,
            ':location_id' => $location_id
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT controller_known_locations failed : ' . $e->getMessage(), ['controller_id' => $controller_id, 'location_id' => $location_id], 'error');
        return null;
    }
    return $row ?: null;
}

/**
 * Upsert a CKL row for (controller, location). Only fills found_secret when the caller passes it truthy.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : observing controller id
 * @param int $location_id : known location id
 * @param int $turn_number : turn of discovery
 * @param bool $found_secret : monotonic flag — only persisted if truthy
 * @return int|string|null : existing/inserted row id (string from lastInsertId), or NULL on hard-fail
 */
function addLocationToCKL(PDO $pdo, int $controller_id, int $location_id, int $turn_number, bool $found_secret): int|string|null
{
    if (strtolower((string) getConfig($pdo, 'DEBUG')) == 'true') {
        $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;
    }
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, ['location_id' => $location_id, 'turn_number' => $turn_number, 'found_secret' => $found_secret], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];

    $ckl_existing_record_id = null;

    // Search for the existing controller-Worker combo
    $sql = "SELECT id FROM {$prefix}controller_known_locations
        WHERE controller_id = :controller_id
            AND location_id = :location_id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':controller_id' => $controller_id,
        ':location_id' => $location_id
    ]);
    $existingRecord = $stmt->fetch(PDO::FETCH_ASSOC);
    game_error_log(__FUNCTION__, 'existingRecord lookup', ['existingRecord' => $existingRecord], 'debug');

    if (!empty($existingRecord)) {
        try {
            $ckl_existing_record_id = $existingRecord['id'];
            // Update if record exists
            $sql = sprintf(
                "UPDATE {$prefix}controller_known_locations
                SET last_discovery_turn = :turn_number
                %s
                WHERE id = :id",
                $found_secret ? ", found_secret = :found_secret" : ""
            );
            $stmt = $pdo->prepare($sql);
            if ($found_secret) {
                $stmt->bindParam(':found_secret', $found_secret, PDO::PARAM_BOOL);
            }
            $stmt->bindParam(':turn_number', $turn_number, PDO::PARAM_INT);
            $stmt->bindParam(':id', $existingRecord['id'], PDO::PARAM_INT);
            $stmt->execute();
        } catch (PDOException $e) {
            game_error_log(__FUNCTION__, 'UPDATE controller_known_locations failed : ' . $e->getMessage(), ['id' => $existingRecord['id'] ?? null, 'controller_id' => $controller_id, 'location_id' => $location_id], 'warning');
        }
    } else {
        try {
            // Insert if record doesn't exist
            $sqlInsert = "INSERT INTO {$prefix}controller_known_locations (
                controller_id, location_id, found_secret, first_discovery_turn, last_discovery_turn
            ) VALUES (
                :cid, :lid, :found_secret, :first_discovery_turn, :last_discovery_turn
            )";
            $insertStmt = $pdo->prepare($sqlInsert);
            $insertStmt->bindParam(':cid', $controller_id, PDO::PARAM_INT);
            $insertStmt->bindParam(':lid', $location_id, PDO::PARAM_INT);
            $insertStmt->bindParam(':found_secret', $found_secret, PDO::PARAM_BOOL);
            $insertStmt->bindParam(':first_discovery_turn', $turn_number, PDO::PARAM_INT);
            $insertStmt->bindParam(':last_discovery_turn', $turn_number, PDO::PARAM_INT);
            $insertStmt->execute();
            $ckl_existing_record_id = $pdo->lastInsertId();
        } catch (PDOException $e) {
            game_error_log(__FUNCTION__, 'INSERT INTO controller_known_locations failed : ' . $e->getMessage(), ['controller_id' => $controller_id, 'location_id' => $location_id, 'turn_number' => $turn_number], 'warning');
        }
    }
    return $ckl_existing_record_id;
}

/**
 * Show the owned artefacts of a controller.
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : owning controller id
 * @return string : HTML fragment listing artefacts
 */
function showOwnedArtefacts(PDO $pdo, int $controller_id): string
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, [], 'debug');

    $html = '';
    $prefix = $_SESSION['GAME_PREFIX'];
    $sql = "SELECT artefacts.name, artefacts.description, artefacts.full_description, locations.name AS location_name
        FROM {$prefix}artefacts artefacts
        JOIN {$prefix}locations locations ON artefacts.location_id = locations.id
        WHERE locations.controller_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$controller_id]);
    $artefacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($artefacts)) {
        $html .= '<ul>';
        foreach ($artefacts as $artefact) {
            $locationLabel = !empty($artefact['location_name']) ? $artefact['location_name'] : 'sans lieu';
            $html .= sprintf(
                '<li><strong>%s</strong> (Lieu : %s) : %s %s</li>',
                $artefact['name'],
                $locationLabel,
                $artefact['description'],
                $artefact['full_description']
            );
        }
        $html .= '</ul>';
    }
    return $html;
}

/**
 * Build HTML to give knowledge (agent or location) from one controller to another.
 *
 * @param PDO $pdo : database connection
 * @param string $origin : 'controller' (player view) or 'admin' (management view)
 * @param int|null $controller_id : giver controller id, NULL for admin origin
 * @return string : HTML block with the two gift forms
 */
function buildGiveKnowledgeHTML(PDO $pdo, string $origin = 'controller', int|null $controller_id = null): string
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with origin : ' . $origin, ['controller_id' => $controller_id], 'debug');

    $html = '';

    $returnLink = '/controllers/action.php';
    if ($origin == 'admin') {
        $returnLink = '/controllers/management.php';
    }


    $zones = getZonesArray($pdo);

    // Both gift forms are method="GET" : controller_id only reaches action.php as a form field.
    $controllerIdInput = sprintf('<input type="hidden" name="controller_id" value="%s">', $controller_id);

    $zoneSearchElement = '';
    if ($origin == 'admin') {
        $zoneSearchElement = showZoneSelect($pdo, $zones, null, false, false, true);
    }

    $enemyWorkerOptions = '';
    // For each zone
    if ($origin != 'admin') {
        // Read once : buildEnemyWorkerListing would re-read both per zone.
        $mechanics = getMechanics($pdo);
        $giftTurnNumber = $mechanics['turncounter'];
        $giftWindow = getConfig($pdo, 'attackTimeWindow');

        foreach ($zones as $zone) {
            $listing = buildEnemyWorkerListing($pdo, $zone['id'], $controller_id, $giftTurnNumber, $giftWindow);
            // Only 'recent' : an agent leaves the gift list when it leaves the attack list.
            $recentWorkers = $listing['recent']['unaffiliated'];
            foreach ($listing['recent']['networks'] as $network) {
                $recentWorkers = array_merge($recentWorkers, $network['workers']);
            }
            foreach ($recentWorkers as $enemyWorker) {
                $enemyWorkerOptions .= sprintf('<option value="%1$s"> %2$s (%3$s)</option>', $enemyWorker['discovered_worker_id'], $enemyWorker['name'], $zone['name']);
            }
        }
    } else {
        // select from all workers
        $prefix = $_SESSION['GAME_PREFIX'];
        $sql = "SELECT w.id AS worker_id, CONCAT (w.firstname, ' ', w.lastname) AS name, z.name AS zone_name FROM {$prefix}workers w JOIN {$prefix}zones z ON w.zone_id = z.id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $workers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($workers as $worker) {
            $enemyWorkerOptions .= sprintf('<option value="%1$s"> %2$s (%3$s)</option>', $worker['worker_id'], $worker['name'], $worker['zone_name']);
        }
    }
    $enemyWorkersSelect = sprintf(
        "
        <div class='control for-select'>
            <div class='select is-fullwidth'>
                <select id='enemyWorkersSelect' name='enemy_worker_id' required>
                    <option value=\"\">Sélectionner un agent</option>
                    %s
                </select>
            </div>
        </div>
        ",
        $enemyWorkerOptions
    );

    $controllers = getControllers($pdo, null, null, ($origin != 'admin'), ($origin != 'admin') ? $controller_id : null);
    $htmlGiftInformationAgent = sprintf(
        '
        <form action="/%s/%s" method="GET">
        <h4 class="title is-5 mt-5">Sur les agents connus:</h4>
            %s%s
            <div class="field">
                Sélectionner une faction à informer : %s
            </div>
            <div class="field">
                Sélectionner un agent connu: 
                %s
            </div>
            <div class="field">
                <div class="control">
                    <input type="submit" name="giftInformationAgent" value="Donner l\'information" class="button is-link">
                </div>
            </div>
        </form>',
        $_SESSION['FOLDER'],
        $returnLink,
        $controllerIdInput,
        $zoneSearchElement,
        showControllerSelect($controllers, $controller_id, 'target_controller_id'),
        $enemyWorkersSelect
    );


    $knownLocationsOptions = '';
    if ($origin == 'admin') {
        $locations = getLocationsArray($pdo);
        foreach ($locations as $location) {
            $knownLocationsOptions .= sprintf('<option value="%1$s"> %2$s (%3$s)</option>', $location['id'], $location['name'], $location['zone_name']);
        }
    } else {
        // Exclude own from CKL — listControllerLinkedLocations adds them once.
        $controllerKnownLocations = listControllerKnownLocations($pdo, $controller_id, false, false, true);
        $controllerLinkedLocations = listControllerLinkedLocations($pdo, $controller_id);
        foreach ($zones as $zone) {
            if (isset($controllerKnownLocations[$zone['id']])) {
                foreach ($controllerKnownLocations[$zone['id']]['locations'] as $location) {
                    $knownLocationsOptions .= sprintf('<option value="%1$s"> %2$s (%3$s)</option>', $location['id'], $location['name'], $zone['name']);
                }
            }
            if (isset($controllerLinkedLocations[$zone['id']])) {
                foreach ($controllerLinkedLocations[$zone['id']]['locations'] as $location) {
                    $knownLocationsOptions .= sprintf('<option value="%1$s"> %2$s (%3$s)</option>', $location['id'], $location['name'], $zone['name']);
                }
            }
        }
    }
    $knownLocationsSelect = sprintf(
        "
        <div class='control for-select'>
            <div class='select is-fullwidth'>
                <select id='locationsSelect' name='location_id' required>
                    <option value=\"\">Sélectionner un lieu</option>
                    %s
                </select>
            </div>
        </div>
        ",
        $knownLocationsOptions
    );

    $htmlGiftInformationLocation = sprintf(
        '
        <form action="/%s/%s" method="GET" >
        <h4 class="title is-5 mt-5">Sur les lieux connus:</h4>
            %s
            <div class="field">
                Sélectionner une faction à informer : %s
            </div>
            <div class="field">
                Sélectionner un lieu connu: 
                %s
            </div>
            <div class="field">
                <div class="control">
                    <input type="submit" name="giftInformationLocation" value="Donner l\'information" class="button is-link">
                </div>
            </div>
        </form>',
        $_SESSION['FOLDER'],
        $returnLink,
        $controllerIdInput,
        showControllerSelect($controllers, $controller_id, 'target_controller_id'),
        $knownLocationsSelect
    );

    $html = '<div class="box mb-5"><details><summary class="title is-5">Donner des informations :</summary>';
    $html .= $htmlGiftInformationAgent;
    $html .= $htmlGiftInformationLocation;
    $html .= '</details></div>';
    return $html;
}

/**
 * Append a row to information_gift_logs. Silent on error; the caller's actual
 * gift-information action has already succeeded (CKE/CKL row written) and we
 * don't want the log failure to surface as a user-facing error.
 *
 * @param PDO $pdo : database connection
 * @param int $giver_id : giver controller id
 * @param int $recipient_id : recipient controller id
 * @param string $target_type : 'agent' | 'location'
 * @param int $target_id : worker_id or location_id
 * @param int $turn : current turn number
 * @param string|null $zone_name : zone recorded at gift time, frozen against later moves
 * @return void
 */
function logInformationGift(PDO $pdo, int $giver_id, int $recipient_id, string $target_type, int $target_id, int $turn, string|null $zone_name = null): void
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with giver_id : ' . $giver_id, ['recipient_id' => $recipient_id, 'target_type' => $target_type, 'target_id' => $target_id, 'turn' => $turn], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    try {
        $stmt = $pdo->prepare("INSERT INTO {$prefix}information_gift_logs
            (giver_controller_id, recipient_controller_id, target_type, target_id, zone_name, turn)
            VALUES (:giver, :recipient, :type, :tid, :zone_name, :turn)");
        $stmt->execute([
            ':giver'     => (int)$giver_id,
            ':recipient' => (int)$recipient_id,
            ':type'      => $target_type,
            ':tid'       => (int)$target_id,
            ':zone_name' => $zone_name,
            ':turn'      => (int)$turn,
        ]);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'INSERT information_gift_logs failed : ' . $e->getMessage(), ['giver_id' => $giver_id, 'recipient_id' => $recipient_id, 'target_type' => $target_type, 'target_id' => $target_id, 'turn' => $turn], 'warning');
    }
}

/**
 * Fetch information gifts received by a controller, newest first.
 * Each row resolves `target_label` via the appropriate table:
 *   target_type='agent'    -> worker firstname + lastname
 *   target_type='location' -> location name
 *
 * @param PDO $pdo : database connection
 * @param int $controller_id : recipient controller id
 * @return array : rows ['turn', 'giver', 'target_type', 'target_id', 'zone_name', 'target_label']
 */
function getInformationGiftsReceived(PDO $pdo, int $controller_id): array
{
    // $GLOBALS['DEBUG_LOG_SECTIONS'][] = __FUNCTION__;  // uncomment to log DEBUG events from this function
    game_error_log(__FUNCTION__, 'START with controller_id : ' . $controller_id, [], 'debug');

    $prefix = $_SESSION['GAME_PREFIX'];
    try {
        $sql = "SELECT
            l.turn,
            l.target_type,
            l.target_id,
            l.zone_name,
            CONCAT(c.firstname, ' ', c.lastname) AS giver
        FROM {$prefix}information_gift_logs l
        JOIN {$prefix}controllers c ON l.giver_controller_id = c.id
        WHERE l.recipient_controller_id = :recipient
        ORDER BY l.turn DESC, l.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':recipient' => (int)$controller_id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        game_error_log(__FUNCTION__, 'SELECT information_gift_logs failed : ' . $e->getMessage(), ['controller_id' => $controller_id], 'error');
        return [];
    }

    foreach ($rows as &$row) {
        if ($row['target_type'] === 'agent') {
            $w = $pdo->prepare("SELECT CONCAT(firstname, ' ', lastname) AS label FROM {$prefix}workers WHERE id = :id");
            $w->execute([':id' => (int)$row['target_id']]);
            $row['target_label'] = $w->fetchColumn() ?: '#'.(int)$row['target_id'];
        } elseif ($row['target_type'] === 'location') {
            $row['target_label'] = getLocationName($pdo, (int)$row['target_id']) ?? '#'.(int)$row['target_id'];
        } else {
            $row['target_label'] = '#'.(int)$row['target_id'];
        }
    }
    return $rows;
}
