<?php
session_start();

$login_error = "";
$is_logged = isset($_SESSION["plcs_auditor_logged"]) && $_SESSION["plcs_auditor_logged"] === true;

if (isset($_GET["logout"])) {
    $_SESSION = array();
    session_destroy();
    header("Location: index.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["usuario"], $_POST["password"])) {
    $usuario = trim($_POST["usuario"]);
    $password = trim($_POST["password"]);

    if ($usuario === "ramiro" && $password === "2001") {
        $_SESSION["plcs_auditor_logged"] = true;
        $_SESSION["plcs_auditor_usuario"] = $usuario;
        header("Location: index.php");
        exit;
    }

    $login_error = "Usuario o contrasena incorrectos.";
}

function h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function plc_is_active_value($logica, $valor)
{
    return (intval($logica) === 0 && intval($valor) === 1) || (intval($logica) === 1 && intval($valor) === 0);
}

function plc_duration_text($start, $end = null)
{
    if (!$start) {
        return "";
    }

    $start_time = strtotime($start);
    $end_time = $end ? strtotime($end) : time();

    if (!$start_time || !$end_time || $end_time < $start_time) {
        return "";
    }

    $seconds = $end_time - $start_time;
    $days = floor($seconds / 86400);
    $hours = floor(($seconds % 86400) / 3600);
    $minutes = floor(($seconds % 3600) / 60);

    return $days . " dias, " . $hours . " horas, " . $minutes . " minutos";
}

if ($is_logged && isset($_GET["action"]) && $_GET["action"] === "history") {
    header("Content-Type: application/json; charset=utf-8");
    require_once __DIR__ . "/../../Connections/sagarbe.php";

    $sensor_id = isset($_GET["sensor_id"]) ? intval($_GET["sensor_id"]) : 0;
    $response = array(
        "ok" => false,
        "sensor" => null,
        "events" => array(),
        "error" => ""
    );

    if ($sensor_id <= 0) {
        $response["error"] = "Sensor no valido.";
        echo json_encode($response);
        exit;
    }

    $sensor_sql = "
        SELECT p.id, p.centro, l.cadena, p.sensor, p.logica, p.estado, p.descripcion, p.modificacion
        FROM plc p
        LEFT JOIN locales l ON l.codigo = p.centro
        WHERE p.id = $sensor_id
        LIMIT 1
    ";
    $sensor_result = mysql_query($sensor_sql, $sagarbe);

    if (!$sensor_result) {
        $response["error"] = mysql_error();
        echo json_encode($response);
        exit;
    }

    $sensor = mysql_fetch_assoc($sensor_result);
    mysql_free_result($sensor_result);

    if (!$sensor) {
        $response["error"] = "No se ha encontrado el sensor.";
        echo json_encode($response);
        exit;
    }

    $history_sql = "
        SELECT id, valor, fecha, anterior_cambio, usr
        FROM plc_registro
        WHERE sensor = $sensor_id
        ORDER BY fecha ASC, id ASC
    ";
    $history_result = mysql_query($history_sql, $sagarbe);

    if (!$history_result) {
        $response["error"] = mysql_error();
        echo json_encode($response);
        exit;
    }

    $open_event = null;
    $events = array();
    while ($row = mysql_fetch_assoc($history_result)) {
        $is_active = plc_is_active_value($sensor["logica"], $row["valor"]);

        if ($is_active) {
            if ($open_event === null) {
                $open_event = array(
                    "inicio" => $row["fecha"],
                    "cierre" => null,
                    "estado" => "Abierto",
                    "valor_inicio" => $row["valor"],
                    "valor_cierre" => null,
                    "usuario_inicio" => $row["usr"],
                    "usuario_cierre" => "",
                    "duracion" => plc_duration_text($row["fecha"]),
                    "registro_inicio" => $row["id"],
                    "registro_cierre" => ""
                );
            }
        } elseif ($open_event !== null) {
            $open_event["cierre"] = $row["fecha"];
            $open_event["estado"] = "Cerrado";
            $open_event["valor_cierre"] = $row["valor"];
            $open_event["usuario_cierre"] = $row["usr"];
            $open_event["duracion"] = plc_duration_text($open_event["inicio"], $row["fecha"]);
            $open_event["registro_cierre"] = $row["id"];
            $events[] = $open_event;
            $open_event = null;
        }
    }
    mysql_free_result($history_result);

    if ($open_event !== null) {
        $open_event["duracion"] = plc_duration_text($open_event["inicio"]);
        $events[] = $open_event;
    } elseif (plc_is_active_value($sensor["logica"], $sensor["estado"]) && count($events) === 0 && $sensor["modificacion"]) {
        $events[] = array(
            "inicio" => $sensor["modificacion"],
            "cierre" => null,
            "estado" => "Abierto",
            "valor_inicio" => $sensor["estado"],
            "valor_cierre" => null,
            "usuario_inicio" => "",
            "usuario_cierre" => "",
            "duracion" => plc_duration_text($sensor["modificacion"]),
            "registro_inicio" => "",
            "registro_cierre" => ""
        );
    }

    $response["ok"] = true;
    $response["sensor"] = array(
        "id" => $sensor["id"],
        "centro" => $sensor["centro"],
        "cadena" => $sensor["cadena"],
        "sensor" => $sensor["sensor"],
        "logica" => $sensor["logica"],
        "estado" => $sensor["estado"],
        "descripcion" => $sensor["descripcion"]
    );
    $response["events"] = array_reverse($events);

    echo json_encode($response);
    exit;
}

if ($is_logged && isset($_GET["action"]) && $_GET["action"] === "local") {
    header("Content-Type: application/json; charset=utf-8");
    require_once __DIR__ . "/../../Connections/sagarbe.php";

    $codigo = isset($_GET["codigo"]) ? trim($_GET["codigo"]) : "";
    $response = array(
        "ok" => false,
        "local" => null,
        "error" => ""
    );

    if ($codigo === "") {
        $response["error"] = "Codigo de centro no valido.";
        echo json_encode($response);
        exit;
    }

    $codigo_sql = mysql_real_escape_string($codigo, $sagarbe);
    $local_sql = "
        SELECT codigo, pais, cadena, tel1, tel2, mail, activo, adif
        FROM locales
        WHERE codigo = '$codigo_sql'
        LIMIT 1
    ";
    $local_result = mysql_query($local_sql, $sagarbe);

    if (!$local_result) {
        $response["error"] = mysql_error();
        echo json_encode($response);
        exit;
    }

    $local = mysql_fetch_assoc($local_result);
    mysql_free_result($local_result);

    if (!$local) {
        $response["error"] = "No se ha encontrado el local.";
        echo json_encode($response);
        exit;
    }

    $response["ok"] = true;
    $response["local"] = $local;

    echo json_encode($response);
    exit;
}

if ($is_logged && isset($_GET["action"]) && $_GET["action"] === "incidence") {
    header("Content-Type: application/json; charset=utf-8");
    require_once __DIR__ . "/../../Connections/sagarbe.php";

    $codigo = isset($_GET["codigo"]) ? intval($_GET["codigo"]) : 0;
    $response = array(
        "ok" => false,
        "incidence" => null,
        "error" => ""
    );

    if ($codigo <= 0) {
        $response["error"] = "Numero de incidencia no valido.";
        echo json_encode($response);
        exit;
    }

    $incidence_sql = "
        SELECT
            pt.codigo,
            pt.cliente,
            pt.local,
            (SELECT cadena FROM locales WHERE locales.codigo = pt.local LIMIT 1) AS cadena,
            pt.usr,
            pt.delegado,
            DATE_FORMAT(pt.fecha_inicio, '%Y-%m-%d %H:%i') AS fecha_inicio,
            DATE_FORMAT(pt.fecha_actuacion, '%Y-%m-%d %H:%i') AS fecha_actuacion,
            DATE_FORMAT(pt.fecha_prevista, '%Y-%m-%d %H:%i') AS fecha_prevista,
            DATE_FORMAT(pt.fecha_resolucion, '%Y-%m-%d %H:%i') AS fecha_resolucion,
            pt.ti,
            pt.tp,
            pt.cp,
            (SELECT texto FROM tipo_peticion WHERE tipo_peticion.codigo = pt.tp AND idioma = 'ES' LIMIT 1) AS familia,
            (SELECT texto FROM codigo_peticion WHERE codigo_peticion.codigo = pt.cp AND idioma = 'ES' LIMIT 1) AS subfamilia,
            pt.prioridad,
            pt.descripcion,
            pt.localizacion,
            pt.proveedor,
            (SELECT Nombre_comercial FROM proovedores WHERE proovedores.codigo = pt.proveedor LIMIT 1) AS proveedor_n,
            pt.mail,
            pt.tel,
            pt.estado,
            (SELECT texto FROM estados WHERE estados.cod = pt.estado LIMIT 1) AS estado_texto,
            pt.coste,
            pt.valor,
            pt.coste_estimativo,
            pt.referencia,
            pt.maquina
        FROM partes_trabajo pt
        WHERE pt.codigo = $codigo
        LIMIT 1
    ";
    $incidence_result = mysql_query($incidence_sql, $sagarbe);

    if (!$incidence_result) {
        $response["error"] = mysql_error();
        echo json_encode($response);
        exit;
    }

    $incidence = mysql_fetch_assoc($incidence_result);
    mysql_free_result($incidence_result);

    if (!$incidence) {
        $response["error"] = "No se ha encontrado la incidencia.";
        echo json_encode($response);
        exit;
    }

    $response["ok"] = true;
    $response["incidence"] = $incidence;

    echo json_encode($response);
    exit;
}

if ($is_logged && isset($_GET["action"]) && $_GET["action"] === "incidence_actions") {
    header("Content-Type: application/json; charset=utf-8");
    require_once __DIR__ . "/../../Connections/sagarbe.php";

    $codigo = isset($_GET["codigo"]) ? intval($_GET["codigo"]) : 0;
    $response = array(
        "ok" => false,
        "actions" => array(),
        "error" => ""
    );

    if ($codigo <= 0) {
        $response["error"] = "Numero de incidencia no valido.";
        echo json_encode($response);
        exit;
    }

    $actions_sql = "
        SELECT accion, DATE_FORMAT(fecha, '%Y-%m-%d %H:%i') AS fecha, usr, valornuevo
        FROM acciones
        WHERE incidencia = $codigo
        ORDER BY fecha DESC
    ";
    $actions_result = mysql_query($actions_sql, $sagarbe);

    if (!$actions_result) {
        $response["error"] = mysql_error();
        echo json_encode($response);
        exit;
    }

    while ($action = mysql_fetch_assoc($actions_result)) {
        $response["actions"][] = $action;
    }
    mysql_free_result($actions_result);

    $response["ok"] = true;

    echo json_encode($response);
    exit;
}

$plcs = array();
$query_error = "";
$total = 0;
$max_dias = 0;
$centros = array();
$incidencias = 0;
$activadas = 0;
$centros_disponibles = array();
$view = (isset($_GET["view"]) && $_GET["view"] === "entradas") ? "entradas" : "activadas";
$centro_param = isset($_GET["centro"]) ? $_GET["centro"] : array();
$centros_filtro = array();
if (is_array($centro_param)) {
    foreach ($centro_param as $centro_item) {
        $centro_item = trim($centro_item);
        if ($centro_item !== "" && !in_array($centro_item, $centros_filtro)) {
            $centros_filtro[] = $centro_item;
        }
    }
} else {
    $centro_param = trim($centro_param);
    if ($centro_param !== "") {
        $centros_filtro[] = $centro_param;
    }
}
$centro_filtro = implode(", ", $centros_filtro);
$has_center_filter = count($centros_filtro) > 0;
$page_title = $view === "entradas" ? "Entradas PLC por centro" : "Auditor PLCs";
$page_subtitle = $view === "entradas" ? "Todas las entradas PLC de los centros seleccionados" : "Senales activas fuera de logica desde hace mas de 48 horas";

if ($is_logged) {
    require_once __DIR__ . "/../../Connections/sagarbe.php";

    if ($view === "entradas") {
        $centers_sql = "
            SELECT DISTINCT p.centro, l.cliente, l.cadena
            FROM plc p
            INNER JOIN plc_centros c ON c.centro = p.centro
            INNER JOIN locales l ON l.codigo = p.centro
            ORDER BY p.centro ASC
        ";
        $centers_result = mysql_query($centers_sql, $sagarbe);

        if ($centers_result) {
            while ($center_row = mysql_fetch_assoc($centers_result)) {
                $centros_disponibles[] = $center_row;
            }
            mysql_free_result($centers_result);
        }
    }

    if ($view === "activadas" || $has_center_filter) {
        $where_extra = "";

        if ($view === "entradas") {
            $centros_sql = array();
            foreach ($centros_filtro as $centro_item) {
                $centros_sql[] = "'" . mysql_real_escape_string($centro_item, $sagarbe) . "'";
            }
            $where_extra = "WHERE p.centro IN (" . implode(", ", $centros_sql) . ")";
        } else {
            $where_extra = "
                WHERE p.activo = 1
                  AND c.activo = 1
                  AND (
                        (p.logica = 0 AND p.estado = 1)
                        OR
                        (p.logica = 1 AND p.estado = 0)
                      )
                  AND p.modificacion < DATE_SUB(NOW(), INTERVAL 2 DAY)
            ";
        }

        $sql = "
            SELECT
                p.id,
                p.centro,
                l.cliente,
                l.cadena,
                p.sensor,
                p.logica,
                p.estado,
                p.descripcion,
                p.activo,
                p.ninc,
                p.modificacion,
                CASE
                    WHEN (p.logica = 0 AND p.estado = 1) OR (p.logica = 1 AND p.estado = 0) THEN 1
                    ELSE 0
                END AS esta_activado,
                CASE
                    WHEN ((p.logica = 0 AND p.estado = 1) OR (p.logica = 1 AND p.estado = 0)) AND p.modificacion IS NOT NULL THEN TIMESTAMPDIFF(DAY, p.modificacion, NOW())
                    ELSE 0
                END AS dias_activado,
                CASE
                    WHEN ((p.logica = 0 AND p.estado = 1) OR (p.logica = 1 AND p.estado = 0)) AND p.modificacion IS NOT NULL THEN MOD(TIMESTAMPDIFF(HOUR, p.modificacion, NOW()), 24)
                    ELSE 0
                END AS horas_activado,
                CASE
                    WHEN ((p.logica = 0 AND p.estado = 1) OR (p.logica = 1 AND p.estado = 0)) AND p.modificacion IS NOT NULL THEN MOD(TIMESTAMPDIFF(MINUTE, p.modificacion, NOW()), 60)
                    ELSE 0
                END AS minutos_activado,
                CASE
                    WHEN ((p.logica = 0 AND p.estado = 1) OR (p.logica = 1 AND p.estado = 0)) AND p.modificacion IS NOT NULL THEN CONCAT(
                        TIMESTAMPDIFF(DAY, p.modificacion, NOW()), ' dias, ',
                        MOD(TIMESTAMPDIFF(HOUR, p.modificacion, NOW()), 24), ' horas, ',
                        MOD(TIMESTAMPDIFF(MINUTE, p.modificacion, NOW()), 60), ' minutos'
                    )
                    ELSE 'Sin activar'
                END AS tiempo_activado
            FROM plc p
            INNER JOIN plc_centros c ON c.centro = p.centro
            INNER JOIN locales l ON l.codigo = p.centro
            $where_extra
            ORDER BY p.centro ASC, p.sensor ASC
        ";

        $result = mysql_query($sql, $sagarbe);

        if ($result) {
            while ($row = mysql_fetch_assoc($result)) {
                $plcs[] = $row;
                $centros[$row["centro"]] = true;
                if (intval($row["ninc"]) > 0) {
                    $incidencias++;
                }
                if (intval($row["esta_activado"]) === 1) {
                    $activadas++;
                }
                if (intval($row["dias_activado"]) > $max_dias) {
                    $max_dias = intval($row["dias_activado"]);
                }
            }
            $total = count($plcs);
            mysql_free_result($result);
        } else {
            $query_error = mysql_error();
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Auditor PLCs</title>
    <link href="../../APP/public/css/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --app-bg: #f4f7fb;
            --app-ink: #162033;
            --app-muted: #667085;
            --app-line: #d9e2ef;
            --app-blue: #0b5cad;
            --app-blue-dark: #083f79;
            --app-red: #c83232;
            --app-amber: #a96800;
        }

        body {
            min-height: 100vh;
            color: var(--app-ink);
            background: var(--app-bg);
            font-family: Arial, Helvetica, sans-serif;
            letter-spacing: 0;
        }

        body.app-logged {
            overflow: hidden;
        }

        .login-shell {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }

        .login-panel {
            width: 100%;
            max-width: 420px;
            background: #fff;
            border: 1px solid var(--app-line);
            border-radius: 8px;
            box-shadow: 0 18px 45px rgba(22, 32, 51, .12);
            padding: 32px;
        }

        .mb-2 {
            margin-bottom: 8px;
        }

        .mb-3 {
            margin-bottom: 16px;
        }

        .mb-4 {
            margin-bottom: 24px;
        }

        .py-2 {
            padding-top: 8px;
            padding-bottom: 8px;
        }

        .fw-bold {
            font-weight: 700;
        }

        .w-100 {
            width: 100%;
        }

        .d-none {
            display: none !important;
        }

        .header-container,
        .main-container {
            padding-left: 24px;
            padding-right: 24px;
        }

        .header-container {
            padding-top: 16px;
            padding-bottom: 16px;
        }

        .main-container {
            padding-top: 24px;
            padding-bottom: 24px;
            height: calc(100vh - 77px);
            display: flex;
            flex-direction: column;
            min-height: 0;
        }

        .header-row,
        .header-actions {
            display: flex;
            align-items: center;
        }

        .header-row {
            justify-content: space-between;
            gap: 16px;
        }

        .header-actions {
            gap: 8px;
        }

        .nav-tabs-lite {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
        }

        .nav-tabs-lite .btn.active {
            color: #fff;
            background: var(--app-blue);
            border-color: var(--app-blue);
        }

        .brand-mark {
            width: 44px;
            height: 44px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            background: var(--app-blue);
            font-weight: 700;
            margin-bottom: 18px;
        }

        .app-header {
            background: #fff;
            border-bottom: 1px solid var(--app-line);
            position: sticky;
            top: 0;
            z-index: 20;
        }

        .app-title {
            font-size: 21px;
            font-weight: 700;
            margin: 0;
        }

        .subtle {
            color: var(--app-muted);
            font-size: 13px;
        }

        .metric-card {
            background: #fff;
            border: 1px solid var(--app-line);
            border-radius: 8px;
            padding: 18px;
            min-height: 108px;
        }

        .metric-col {
            margin-bottom: 15px;
        }

        .metric-label {
            color: var(--app-muted);
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .metric-value {
            font-size: 30px;
            line-height: 1.1;
            font-weight: 700;
            margin-top: 8px;
        }

        .metric-current {
            color: #067647;
        }

        .metric-total {
            color: var(--app-red);
        }

        .metric-separator {
            color: #98a2b3;
            padding: 0 2px;
        }

        .toolbar,
        .table-wrap {
            background: #fff;
            border: 1px solid var(--app-line);
            border-radius: 8px;
        }

        .main-container > .row,
        .toolbar {
            flex: 0 0 auto;
        }

        .toolbar {
            padding: 18px 20px;
        }

        .table-wrap {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            min-height: 0;
            overflow: hidden;
        }

        .table-wrap > .table-responsive {
            flex: 1 1 auto;
            min-height: 0;
            overflow: auto;
        }

        .table-wrap > .empty-state {
            flex: 0 0 auto;
        }

        .filter-row {
            display: flex;
            flex-wrap: nowrap;
            align-items: flex-end;
            gap: 22px;
        }

        .center-filter-row {
            padding-bottom: 16px;
            margin-bottom: 16px;
            border-bottom: 1px solid var(--app-line);
        }

        .filter-row > [class*="col-"] {
            margin-bottom: 10px;
        }

        .filter-search {
            flex: 1 1 auto;
            min-width: 260px;
        }

        .search-save-wrap {
            position: relative;
        }

        .search-save-wrap .form-control {
            padding-right: 42px;
        }

        .multi-select {
            position: relative;
        }

        .multi-select-toggle {
            position: relative;
            width: 100%;
            height: 34px;
            padding: 6px 34px 6px 12px;
            overflow: hidden;
            color: var(--app-ink);
            text-align: left;
            text-overflow: ellipsis;
            white-space: nowrap;
            background: #fff;
            border: 1px solid #cfd8e5;
            border-radius: 6px;
        }

        .multi-select-toggle:after {
            position: absolute;
            right: 12px;
            content: "v";
            color: var(--app-muted);
            font-size: 11px;
        }

        .multi-select-panel {
            position: absolute;
            top: calc(100% + 4px);
            left: 0;
            right: 0;
            z-index: 30;
            display: none;
            background: #fff;
            border: 1px solid var(--app-line);
            border-radius: 8px;
            box-shadow: 0 18px 45px rgba(22, 32, 51, .14);
        }

        .multi-select.is-open .multi-select-panel {
            display: block;
        }

        .multi-select-search {
            padding: 10px;
            border-bottom: 1px solid var(--app-line);
        }

        .multi-select-options {
            max-height: 260px;
            overflow: auto;
            padding: 6px;
        }

        .multi-select-option {
            display: flex;
            gap: 8px;
            align-items: flex-start;
            padding: 7px 8px;
            border-radius: 6px;
            cursor: pointer;
        }

        .multi-select-option:hover {
            background: #eef3f9;
        }

        .multi-select-option input {
            margin-top: 2px;
        }

        .multi-select-code {
            font-weight: 700;
        }

        .multi-select-meta {
            color: var(--app-muted);
            font-size: 12px;
        }

        .multi-select-empty {
            padding: 16px 10px;
            color: var(--app-muted);
            text-align: center;
        }

        .save-search-btn {
            position: absolute;
            top: 50%;
            right: 6px;
            width: 28px;
            height: 28px;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background: transparent;
            color: #475467;
            line-height: 28px;
            transform: translateY(-50%);
        }

        .save-search-btn:hover,
        .save-search-btn:focus {
            background: #eef3f9;
            color: var(--app-blue);
            outline: none;
        }

        .filter-select {
            flex: 0 0 auto;
        }

        .filter-inline-control {
            display: flex;
            align-items: stretch;
            flex-direction: column;
            gap: 4px;
        }

        .filter-inline-control .form-label {
            margin: 0;
            white-space: nowrap;
        }

        .filter-actions {
            display: flex;
            gap: 8px;
            flex: 0 0 auto;
        }

        .filter-actions .btn {
            height: 34px;
            min-width: 120px;
            white-space: nowrap;
        }

        .form-control,
        .form-select,
        .btn {
            border-radius: 6px;
            font-size: 14px;
        }

        .form-control,
        .form-select {
            height: 34px;
            background: #fff;
            border: 1px solid #cfd8e5;
            box-shadow: none;
        }

        .btn-primary {
            background: var(--app-blue);
            border-color: var(--app-blue);
        }

        .btn-primary:hover,
        .btn-primary:focus {
            background: var(--app-blue-dark);
            border-color: var(--app-blue-dark);
        }

        .btn-outline-secondary {
            color: #475467;
            background: #fff;
            border-color: #cfd8e5;
        }

        .btn-outline-secondary:hover,
        .btn-outline-secondary:focus {
            color: var(--app-ink);
            background: #eef3f9;
            border-color: #b8c5d8;
        }

        .table {
            margin-bottom: 0;
            font-size: 13px;
        }

        .table thead th {
            background: #eef3f9;
            color: #344054;
            border-bottom: 1px solid var(--app-line);
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
            position: sticky;
            top: 0;
            z-index: 3;
        }

        .table td {
            vertical-align: middle;
        }

        .description-cell {
            min-width: 260px;
            max-width: 480px;
        }

        .center-cell,
        .incidence-cell,
        .sensor-cell {
            color: var(--app-blue);
            cursor: pointer;
            font-weight: 700;
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .center-cell:hover,
        .incidence-cell:hover,
        .sensor-cell:hover {
            color: var(--app-blue-dark);
        }

        .time-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 8px;
            border-radius: 6px;
            background: #fff4df;
            color: var(--app-amber);
            font-weight: 700;
            white-space: nowrap;
        }

        .state-badge {
            display: inline-flex;
            justify-content: center;
            min-width: 36px;
            padding: 4px 8px;
            border-radius: 6px;
            background: #fee4e2;
            color: var(--app-red);
            font-weight: 700;
        }

        .empty-state {
            padding: 42px 20px;
            text-align: center;
            color: var(--app-muted);
        }

        .modal-header {
            border-bottom-color: var(--app-line);
        }

        .modal-footer {
            border-top-color: var(--app-line);
        }

        .modal-dialog {
            max-height: calc(100vh - 60px);
        }

        #historyModal .modal-dialog,
        #incidenceModal .modal-dialog {
            width: calc(100vw - 80px);
            max-width: 1180px;
        }

        .modal-content {
            max-height: calc(100vh - 60px);
            display: flex;
            flex-direction: column;
        }

        .modal-body {
            overflow: hidden;
            display: flex;
            flex-direction: column;
            min-height: 0;
        }

        .history-summary {
            flex: 0 0 auto;
            background: #f7f9fc;
            border: 1px solid var(--app-line);
            border-radius: 8px;
            padding: 12px 14px;
            margin-bottom: 14px;
        }

        .history-summary-main {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 20px;
            margin-bottom: 5px;
        }

        .history-summary-details {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 18px;
            min-width: 0;
        }

        .history-summary-item {
            color: #53627a;
            font-size: 12px;
        }

        .history-summary-item strong {
            color: #14213d;
            font-weight: 700;
        }

        .history-current-duration {
            display: inline-block;
            color: #17633a;
            font-weight: 700;
        }

        .history-summary-current {
            margin-left: auto;
            text-align: right;
            white-space: nowrap;
        }

        .history-current-duration.is-critical {
            color: #c83232;
        }

        .history-description {
            color: #53627a;
            font-size: 12px;
        }

        .local-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .local-field {
            background: #f7f9fc;
            border: 1px solid var(--app-line);
            border-radius: 8px;
            padding: 10px;
        }

        .local-field-label {
            color: var(--app-muted);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .local-field-value {
            margin-top: 4px;
            color: var(--app-ink);
            font-size: 14px;
            font-weight: 700;
            word-break: break-word;
        }

        .local-field-wide,
        .local-field.local-field-wide {
            grid-column: 1 / -1;
        }

        .incidence-description {
            max-height: 180px;
            overflow: auto;
            white-space: pre-wrap;
            font-weight: 400;
            line-height: 1.45;
        }

        .incidence-actions {
            margin-top: 12px;
            border: 1px solid var(--app-line);
            border-radius: 8px;
            overflow: hidden;
            width: 100%;
        }

        .incidence-actions-title {
            background: #f7f9fc;
            border-bottom: 1px solid var(--app-line);
            color: var(--app-muted);
            font-size: 11px;
            font-weight: 700;
            padding: 9px 10px;
            text-transform: uppercase;
        }

        .incidence-actions-scroll {
            max-height: 220px;
            overflow: auto;
        }

        .incidence-actions .table {
            min-width: 900px;
        }

        .incidence-actions .table th,
        .incidence-actions .table td {
            vertical-align: top;
        }

        .incidence-actions-value {
            min-width: 360px;
            max-width: 620px;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .incidence-actions-empty {
            color: var(--app-muted);
            font-size: 13px;
            padding: 14px 10px;
        }

        .history-stats {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 14px;
        }

        .history-stat {
            flex: 1 1 0;
            min-width: 0;
            background: #fff;
            border: 1px solid var(--app-line);
            border-radius: 8px;
            padding: 10px;
        }

        .history-stat-label {
            color: var(--app-muted);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .history-stat-value {
            margin-top: 5px;
            font-size: 15px;
            font-weight: 700;
            line-height: 1.25;
        }

        .history-chart {
            position: relative;
            background: #fff;
            border: 1px solid var(--app-line);
            border-radius: 8px;
            margin-bottom: 14px;
            padding: 10px 12px 8px;
        }

        .history-chart-title {
            color: var(--app-muted);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .history-chart svg {
            display: block;
            width: 100%;
            height: 150px;
        }

        .history-chart-empty {
            color: var(--app-muted);
            font-size: 13px;
            padding: 18px 0;
            text-align: center;
        }

        .history-chart-tooltip {
            position: absolute;
            display: none;
            max-width: 360px;
            padding: 8px 10px;
            border-radius: 6px;
            background: #162033;
            color: #fff;
            font-size: 12px;
            line-height: 1.45;
            box-shadow: 0 10px 30px rgba(22, 32, 51, .22);
            pointer-events: none;
            z-index: 5;
        }

        .history-chart-tooltip strong {
            display: block;
            font-size: 12px;
            margin-bottom: 3px;
        }

        .history-table-scroll {
            overflow: auto;
            min-height: 180px;
            max-height: calc(100vh - 575px);
            border-top: 1px solid var(--app-line);
        }

        .history-table-scroll .table thead th {
            position: sticky;
            top: 0;
            z-index: 2;
        }

        .status-open,
        .status-closed {
            display: inline-flex;
            align-items: center;
            padding: 4px 8px;
            border-radius: 6px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-open {
            background: #fee4e2;
            color: var(--app-red);
        }

        .status-closed {
            background: #dcfae6;
            color: #067647;
        }

        .history-copy-status {
            margin-right: 10px;
            color: var(--app-muted);
            font-size: 13px;
        }

        @media (max-width: 767.98px) {
            .login-panel {
                padding: 24px;
            }

            .app-title {
                font-size: 18px;
            }

            .metric-card {
                min-height: 96px;
            }

            .header-container,
            .main-container {
                padding-left: 15px;
                padding-right: 15px;
            }

            .header-row {
                display: block;
            }

            .header-actions {
                margin-top: 12px;
            }

            .hide-xs {
                display: none !important;
            }

            .filter-row {
                flex-wrap: wrap;
            }

            .filter-search,
            .filter-select,
            .filter-actions {
                flex: 1 1 100%;
            }

            .modal-dialog {
                max-height: calc(100vh - 20px);
                margin: 10px;
            }

            #historyModal .modal-dialog {
                width: auto;
                max-width: none;
            }

            .history-stat {
                flex-basis: 145px;
                min-width: 145px;
            }

            .modal-content {
                max-height: calc(100vh - 20px);
            }

            .history-table-scroll {
                max-height: calc(100vh - 520px);
            }
        }
    </style>
</head>
<body class="<?php echo $is_logged ? "app-logged" : ""; ?>" data-view="<?php echo h($view); ?>">
<?php if (!$is_logged) { ?>
    <main class="login-shell">
        <section class="login-panel" aria-labelledby="login-title">
            <div class="brand-mark">PLC</div>
            <h1 id="login-title" class="h3 fw-bold mb-2">Auditor PLCs</h1>
            <p class="subtle mb-4">Acceso a senales activas con mas de 48 horas.</p>

            <?php if ($login_error) { ?>
                <div class="alert alert-danger py-2" role="alert"><?php echo h($login_error); ?></div>
            <?php } ?>

            <form method="post" action="index.php" autocomplete="off">
                <div class="mb-3">
                    <label for="usuario" class="form-label">Usuario</label>
                    <input type="text" class="form-control" id="usuario" name="usuario" required autofocus>
                </div>
                <div class="mb-4">
                    <label for="password" class="form-label">Contrasena</label>
                    <input type="password" class="form-control" id="password" name="password" required>
                </div>
                <button type="submit" class="btn btn-primary w-100">Entrar</button>
            </form>
        </section>
    </main>
<?php } else { ?>
    <header class="app-header">
        <div class="container-fluid header-container">
            <div class="header-row">
                <div>
                    <h1 class="app-title"><?php echo h($page_title); ?></h1>
                    <div class="subtle"><?php echo h($page_subtitle); ?></div>
                    <div class="nav-tabs-lite" aria-label="Pantallas">
                        <a class="btn btn-outline-secondary btn-sm <?php echo $view === "activadas" ? "active" : ""; ?>" href="index.php">Activadas 48h</a>
                        <a class="btn btn-outline-secondary btn-sm <?php echo $view === "entradas" ? "active" : ""; ?>" href="index.php?view=entradas">Entradas por centro</a>
                    </div>
                </div>
                <div class="header-actions">
                    <span class="subtle hide-xs">Usuario: <?php echo h($_SESSION["plcs_auditor_usuario"]); ?></span>
                    <a class="btn btn-outline-secondary btn-sm" href="index.php?logout=1">Salir</a>
                </div>
            </div>
        </div>
    </header>

    <main class="container-fluid main-container">
        <?php if ($query_error) { ?>
            <div class="alert alert-danger" role="alert">
                No se ha podido ejecutar la consulta: <?php echo h($query_error); ?>
            </div>
        <?php } ?>

        <div class="row mb-3">
            <div class="col-xs-12 col-sm-6 col-lg-3 metric-col">
                <div class="metric-card">
                    <div class="metric-label" id="metricSignalsLabel"><?php echo $view === "entradas" ? "Entradas encontradas" : "Senales detectadas"; ?></div>
                    <div class="metric-value" id="metricSignals"><?php echo h($total); ?></div>
                    <div class="subtle"><?php echo $view === "entradas" ? "Del centro seleccionado" : "Activas y con centro activo"; ?></div>
                </div>
            </div>
            <div class="col-xs-12 col-sm-6 col-lg-3 metric-col">
                <div class="metric-card">
                    <div class="metric-label">Centros afectados</div>
                    <div class="metric-value" id="metricCenters"><?php echo h(count($centros)); ?></div>
                    <div class="subtle">Agrupado por codigo de centro</div>
                </div>
            </div>
            <div class="col-xs-12 col-sm-6 col-lg-3 metric-col">
                <div class="metric-card">
                    <div class="metric-label" id="metricIncidentsLabel"><?php echo $view === "entradas" ? "Entradas activadas" : "Con incidencia"; ?></div>
                    <div class="metric-value" id="metricIncidents"><?php echo h($view === "entradas" ? $activadas : $incidencias); ?></div>
                    <div class="subtle"><?php echo $view === "entradas" ? "Segun logica y estado actual" : "Registros con NINC informado"; ?></div>
                </div>
            </div>
            <div class="col-xs-12 col-sm-6 col-lg-3 metric-col">
                <div class="metric-card">
                    <div class="metric-label">Maximo activado</div>
                    <div class="metric-value" id="metricMaxDays"><?php echo h($max_dias); ?> d</div>
                    <div class="subtle">Mayor antiguedad detectada</div>
                </div>
            </div>
        </div>

        <section class="toolbar mb-3" aria-label="Filtros">
            <?php if ($view === "entradas") { ?>
                <form class="filter-row center-filter-row" method="get" action="index.php">
                    <input type="hidden" name="view" value="entradas">
                    <div class="filter-search">
                        <label for="centerSearch" class="form-label">Centros</label>
                        <div class="multi-select" id="centerMultiSelect">
                            <button type="button" class="multi-select-toggle" id="centerMultiSelectToggle">Seleccionar centros</button>
                            <div class="multi-select-panel" id="centerMultiSelectPanel">
                                <div class="multi-select-search">
                                    <input type="search" class="form-control" id="centerSearch" placeholder="Buscar por codigo, cliente o cadena" autocomplete="off">
                                </div>
                                <div class="multi-select-options" id="centerOptions">
                                    <?php foreach ($centros_disponibles as $centro_opcion) {
                                        $centro_codigo = (string)$centro_opcion["centro"];
                                        $centro_checked = in_array($centro_codigo, $centros_filtro) ? " checked" : "";
                                        $centro_label = $centro_codigo . " " . $centro_opcion["cliente"] . " " . $centro_opcion["cadena"];
                                    ?>
                                        <label class="multi-select-option" data-search="<?php echo h(strtolower($centro_label)); ?>">
                                            <input type="checkbox" name="centro[]" value="<?php echo h($centro_codigo); ?>"<?php echo $centro_checked; ?>>
                                            <span>
                                                <span class="multi-select-code"><?php echo h($centro_codigo); ?></span>
                                                <span class="multi-select-meta"><?php echo h($centro_opcion["cliente"]); ?> - <?php echo h($centro_opcion["cadena"]); ?></span>
                                            </span>
                                        </label>
                                    <?php } ?>
                                    <div class="multi-select-empty d-none" id="centerOptionsEmpty">Sin centros que coincidan.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">Consultar</button>
                        <a class="btn btn-outline-secondary" href="index.php?view=entradas">Limpiar centro</a>
                    </div>
                </form>
            <?php } ?>
            <div class="filter-row">
                <div class="filter-search">
                    <label for="tableSearch" class="form-label">Buscar</label>
                    <div class="search-save-wrap">
                        <input type="search" class="form-control" id="tableSearch" list="savedSearches" placeholder="Cliente, centro, cadena, sensor, descripcion, incidencia o !texto">
                        <button type="button" id="saveSearch" class="save-search-btn d-none" title="Guardar busqueda">&#128190;</button>
                    </div>
                    <datalist id="savedSearches"></datalist>
                </div>
                <div class="filter-select filter-inline-control">
                    <label for="ageFilter" class="form-label">Antiguedad</label>
                    <select id="ageFilter" class="form-select">
                        <option value="0">Todas</option>
                        <option value="3">3+ dias</option>
                        <option value="7">7+ dias</option>
                        <option value="14">14+ dias</option>
                    </select>
                </div>
                <div class="filter-select filter-inline-control">
                    <label for="sortMode" class="form-label">Orden</label>
                    <select id="sortMode" class="form-select">
                        <option value="center_sensor">Centro / sensor</option>
                        <option value="client_center_sensor">Cliente / centro / sensor</option>
                        <option value="time_active">Tiempo activado</option>
                        <?php if ($view === "entradas") { ?>
                            <option value="state_active">Activadas primero</option>
                        <?php } ?>
                    </select>
                </div>
                <div class="filter-actions">
                    <button type="button" id="clearFilters" class="btn btn-outline-secondary">Limpiar</button>
                    <button type="button" id="exportGrid" class="btn btn-primary">Exportar Excel</button>
                </div>
            </div>
        </section>

        <section class="table-wrap">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="plcTable">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Centro</th>
                        <th>Cliente</th>
                        <th>Cadena</th>
                        <th>Sensor</th>
                        <th>Logica</th>
                        <th>Estado</th>
                        <th>Descripcion</th>
                        <?php if ($view === "entradas") { ?>
                            <th>PLC activo</th>
                            <th>Activada</th>
                        <?php } ?>
                        <th>NINC</th>
                        <th>Modificacion</th>
                        <th>Tiempo activado</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($plcs as $plc) { ?>
                        <tr data-days="<?php echo h($plc["dias_activado"]); ?>"
                            data-center="<?php echo h($plc["centro"]); ?>"
                            data-client="<?php echo h($plc["cliente"]); ?>"
                            data-sensor="<?php echo h($plc["sensor"]); ?>"
                            data-is-active="<?php echo intval($plc["esta_activado"]); ?>"
                            data-has-incident="<?php echo intval($plc["ninc"]) > 0 ? "1" : "0"; ?>">
                            <td><?php echo h($plc["id"]); ?></td>
                            <td class="center-cell"
                                data-center-code="<?php echo h($plc["centro"]); ?>"
                                title="Doble click para ver local"><?php echo h($plc["centro"]); ?></td>
                            <td><?php echo h($plc["cliente"]); ?></td>
                            <td><?php echo h($plc["cadena"]); ?></td>
                            <td class="sensor-cell"
                                data-sensor-id="<?php echo h($plc["id"]); ?>"
                                data-sensor-name="<?php echo h($plc["sensor"]); ?>"
                                title="Doble click para ver historico"><?php echo h($plc["sensor"]); ?></td>
                            <td><?php echo h($plc["logica"]); ?></td>
                            <td><span class="state-badge"><?php echo h($plc["estado"]); ?></span></td>
                            <td class="description-cell"><?php echo h($plc["descripcion"]); ?></td>
                            <?php if ($view === "entradas") { ?>
                                <td><?php echo intval($plc["activo"]) ? "Si" : "No"; ?></td>
                                <td>
                                    <span class="<?php echo intval($plc["esta_activado"]) ? "status-open" : "status-closed"; ?>">
                                        <?php echo intval($plc["esta_activado"]) ? "Si" : "No"; ?>
                                    </span>
                                </td>
                            <?php } ?>
                            <td>
                                <?php if (intval($plc["ninc"]) > 0) { ?>
                                    <span class="incidence-cell"
                                          data-incidence-code="<?php echo h($plc["ninc"]); ?>"
                                          title="Doble click para ver incidencia"><?php echo h($plc["ninc"]); ?></span>
                                <?php } ?>
                            </td>
                            <td><?php echo h($plc["modificacion"]); ?></td>
                            <td><span class="time-badge"><?php echo h($plc["tiempo_activado"]); ?></span></td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <div id="emptyState" class="empty-state <?php echo $total ? "d-none" : ""; ?>">
                <?php echo $view === "entradas" && !$has_center_filter ? "Selecciona uno o varios centros para consultar sus entradas PLC." : "No hay senales que coincidan con los criterios actuales."; ?>
            </div>
        </section>
    </main>

    <div class="modal fade" id="localModal" tabindex="-1" role="dialog" aria-labelledby="localModalTitle">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="localModalTitle">Informacion del local</h4>
                </div>
                <div class="modal-body">
                    <div id="localLoading" class="empty-state">Cargando local...</div>
                    <div id="localError" class="alert alert-danger d-none"></div>
                    <div id="localContent" class="local-grid d-none">
                        <div class="local-field">
                            <div class="local-field-label">Codigo</div>
                            <div class="local-field-value" id="localCode">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Pais</div>
                            <div class="local-field-value" id="localCountry">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Cadena</div>
                            <div class="local-field-value" id="localChain">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Activo</div>
                            <div class="local-field-value" id="localActive">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Telefono 1</div>
                            <div class="local-field-value" id="localPhone1">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Telefono 2</div>
                            <div class="local-field-value" id="localPhone2">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Mail</div>
                            <div class="local-field-value" id="localMail">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">ADIF</div>
                            <div class="local-field-value" id="localAdif">-</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="deleteSearchModal" tabindex="-1" role="dialog" aria-labelledby="deleteSearchModalTitle">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="deleteSearchModalTitle">Borrar busqueda guardada</h4>
                </div>
                <div class="modal-body">
                    <p class="subtle">Se eliminara este criterio guardado:</p>
                    <div class="local-field">
                        <div class="local-field-value" id="deleteSearchText">-</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="button" id="confirmDeleteSearch" class="btn btn-primary">Borrar</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="incidenceModal" tabindex="-1" role="dialog" aria-labelledby="incidenceModalTitle">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="incidenceModalTitle">Informacion de la incidencia</h4>
                </div>
                <div class="modal-body">
                    <div id="incidenceLoading" class="empty-state">Cargando incidencia...</div>
                    <div id="incidenceError" class="alert alert-danger d-none"></div>
                    <div id="incidenceContent" class="local-grid d-none">
                        <div class="local-field">
                            <div class="local-field-label">Incidencia</div>
                            <div class="local-field-value" id="incidenceCode">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Estado</div>
                            <div class="local-field-value" id="incidenceState">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Local</div>
                            <div class="local-field-value" id="incidenceLocal">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Cadena</div>
                            <div class="local-field-value" id="incidenceChain">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Fecha inicio</div>
                            <div class="local-field-value" id="incidenceStart">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Fecha prevista</div>
                            <div class="local-field-value" id="incidenceExpected">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Fecha actuacion</div>
                            <div class="local-field-value" id="incidenceActionDate">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Fecha resolucion</div>
                            <div class="local-field-value" id="incidenceResolution">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Familia</div>
                            <div class="local-field-value" id="incidenceFamily">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Subfamilia</div>
                            <div class="local-field-value" id="incidenceSubfamily">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Prioridad</div>
                            <div class="local-field-value" id="incidencePriority">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Proveedor</div>
                            <div class="local-field-value" id="incidenceProvider">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Referencia</div>
                            <div class="local-field-value" id="incidenceReference">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Maquina</div>
                            <div class="local-field-value" id="incidenceMachine">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Coste</div>
                            <div class="local-field-value" id="incidenceCost">-</div>
                        </div>
                        <div class="local-field">
                            <div class="local-field-label">Valor</div>
                            <div class="local-field-value" id="incidenceValue">-</div>
                        </div>
                        <div class="local-field local-field-wide">
                            <div class="local-field-label">Localizacion</div>
                            <div class="local-field-value" id="incidenceLocation">-</div>
                        </div>
                        <div class="local-field local-field-wide">
                            <div class="local-field-label">Descripcion</div>
                            <div class="local-field-value incidence-description" id="incidenceDescription">-</div>
                        </div>
                        <div class="local-field-wide incidence-actions">
                            <div class="incidence-actions-title">Acciones</div>
                            <div id="incidenceActionsStatus" class="incidence-actions-empty">Cargando acciones...</div>
                            <div id="incidenceActionsTableWrap" class="incidence-actions-scroll d-none">
                                <table class="table table-hover">
                                    <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Usuario</th>
                                        <th>Accion</th>
                                        <th>Valor nuevo</th>
                                    </tr>
                                    </thead>
                                    <tbody id="incidenceActionsRows"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="historyModal" tabindex="-1" role="dialog" aria-labelledby="historyModalTitle">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="historyModalTitle">Historico del sensor</h4>
                </div>
                <div class="modal-body">
                    <div id="historyLoading" class="empty-state">Cargando historico...</div>
                    <div id="historyError" class="alert alert-danger d-none"></div>
                    <div id="historyContent" class="d-none">
                        <div class="history-summary">
                            <div class="history-summary-main">
                                <div class="history-summary-details">
                                    <span class="history-summary-item"><strong>Centro:</strong> <span id="historySensorCenter"></span></span>
                                    <span class="history-summary-item"><strong>Cadena:</strong> <span id="historySensorChain"></span></span>
                                    <span class="history-summary-item"><strong>Logica:</strong> <span id="historySensorLogic"></span></span>
                                    <span class="history-summary-item"><strong>Estado:</strong> <span id="historySensorState"></span></span>
                                </div>
                                <span class="history-summary-item history-summary-current"><strong>Incidente actual:</strong> <span id="historyCurrentDuration" class="history-current-duration">-</span></span>
                            </div>
                            <div id="historySensorDescription" class="history-description"></div>
                        </div>
                        <div class="history-stats" id="historyStats">
                            <div class="history-stat">
                                <div class="history-stat-label">Casos totales</div>
                                <div class="history-stat-value" id="statTotal">0</div>
                            </div>
                            <div class="history-stat">
                                <div class="history-stat-label">Ultimos 6 meses</div>
                                <div class="history-stat-value" id="statSixMonths">0</div>
                            </div>
                            <div class="history-stat">
                                <div class="history-stat-label">Ultimo ano</div>
                                <div class="history-stat-value" id="statYear">0</div>
                            </div>
                            <div class="history-stat">
                                <div class="history-stat-label">Max cerrado</div>
                                <div class="history-stat-value" id="statMax">-</div>
                            </div>
                            <div class="history-stat">
                                <div class="history-stat-label">Min cerrado</div>
                                <div class="history-stat-value" id="statMin">-</div>
                            </div>
                            <div class="history-stat">
                                <div class="history-stat-label">Promedio cerrado</div>
                                <div class="history-stat-value" id="statAvg">-</div>
                            </div>
                        </div>
                        <div class="history-chart">
                            <div class="history-chart-title">Patron de incidentes en el tiempo</div>
                            <div id="historyChart"></div>
                            <div id="historyChartTooltip" class="history-chart-tooltip"></div>
                        </div>
                        <div class="table-responsive history-table-scroll">
                            <table class="table table-hover">
                                <thead>
                                <tr>
                                    <th>Estado</th>
                                    <th>Inicio evento</th>
                                    <th>Cierre evento</th>
                                    <th>Duracion</th>
                                    <th>Usuario activacion</th>
                                    <th>Usuario normalizacion</th>
                                </tr>
                                </thead>
                                <tbody id="historyRows"></tbody>
                            </table>
                        </div>
                    </div>
                    <div id="historyEmpty" class="empty-state d-none">No hay activaciones historicas registradas para este sensor.</div>
                </div>
                <div class="modal-footer">
                    <span id="historyCopyStatus" class="history-copy-status"></span>
                    <button type="button" id="copyHistory" class="btn btn-primary">Copiar para IA</button>
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
<?php } ?>

<script src="../../APP/public/js/jquery/jquery-1.11.2.min.js"></script>
<script src="../../APP/public/js/bootstrap/bootstrap.min.js"></script>
<script>
    $(function () {
        var $rows = $("#plcTable tbody tr");
        var $emptyState = $("#emptyState");
        var $localModal = $("#localModal");
        var $localLoading = $("#localLoading");
        var $localError = $("#localError");
        var $localContent = $("#localContent");
        var $incidenceModal = $("#incidenceModal");
        var $incidenceLoading = $("#incidenceLoading");
        var $incidenceError = $("#incidenceError");
        var $incidenceContent = $("#incidenceContent");
        var $historyModal = $("#historyModal");
        var $historyLoading = $("#historyLoading");
        var $historyError = $("#historyError");
        var $historyContent = $("#historyContent");
        var $historyEmpty = $("#historyEmpty");
        var $historyRows = $("#historyRows");
        var $historyChart = $("#historyChart");
        var $historyChartTooltip = $("#historyChartTooltip");
        var currentHistoryData = null;
        var currentView = $("body").data("view") || "activadas";
        var totalMetrics = calculateTableMetrics($rows);
        var savedSearchesKey = "plcsAuditorSavedSearches";
        var filterStateKey = "plcsAuditorFilterState_" + currentView;
        var pendingDeleteSearch = "";

        function escapeHtml(value) {
            return $("<div>").text(value === null || typeof value === "undefined" ? "" : value).html();
        }

        function updateCenterMultiSelectText() {
            var selected = $("#centerOptions input[type=\"checkbox\"]:checked").map(function () {
                return $(this).val();
            }).get();
            var text = "Seleccionar centros";

            if (selected.length === 1) {
                text = selected[0];
            } else if (selected.length > 1) {
                text = selected.length + " centros seleccionados: " + selected.slice(0, 4).join(", ");
                if (selected.length > 4) {
                    text += "...";
                }
            }

            $("#centerMultiSelectToggle").text(text);
        }

        function filterCenterOptions() {
            var term = $.trim($("#centerSearch").val()).toLowerCase();
            var visible = 0;

            $("#centerOptions .multi-select-option").each(function () {
                var $option = $(this);
                var matches = !term || String($option.data("search") || "").indexOf(term) !== -1;

                $option.toggle(matches);
                if (matches) {
                    visible++;
                }
            });

            $("#centerOptionsEmpty").toggleClass("d-none", visible > 0);
        }

        $("#centerMultiSelectToggle").on("click", function () {
            $("#centerMultiSelect").toggleClass("is-open");
            if ($("#centerMultiSelect").hasClass("is-open")) {
                $("#centerSearch").focus();
            }
        });

        $("#centerSearch").on("input", filterCenterOptions);
        $("#centerOptions").on("change", "input[type=\"checkbox\"]", updateCenterMultiSelectText);
        $("#centerMultiSelect").on("click", function (event) {
            event.stopPropagation();
        });
        $(document).on("click", function () {
            $("#centerMultiSelect").removeClass("is-open");
        });
        updateCenterMultiSelectText();
        filterCenterOptions();

        function calculateTableMetrics($items) {
            var centers = {};
            var signals = 0;
            var incidents = 0;
            var activeEntries = 0;
            var maxDays = 0;

            $items.each(function () {
                var $row = $(this);
                var center = String($row.data("center") || "");
                var days = parseInt($row.data("days"), 10) || 0;

                signals++;

                if (center) {
                    centers[center] = true;
                }

                if (parseInt($row.data("has-incident"), 10) === 1) {
                    incidents++;
                }

                if (parseInt($row.data("is-active"), 10) === 1) {
                    activeEntries++;
                }

                if (days > maxDays) {
                    maxDays = days;
                }
            });

            return {
                signals: signals,
                centers: Object.keys(centers).length,
                incidents: incidents,
                activeEntries: activeEntries,
                maxDays: maxDays
            };
        }

        function metricHtml(current, total, suffix) {
            var unit = suffix || "";

            return "<span class=\"metric-current\">" + escapeHtml(current) + unit + "</span>"
                + "<span class=\"metric-separator\">/</span>"
                + "<span class=\"metric-total\">" + escapeHtml(total) + unit + "</span>";
        }

        function metricSingleHtml(value, suffix) {
            return "<span class=\"metric-current\">" + escapeHtml(value) + (suffix || "") + "</span>";
        }

        function updateDashboardMetrics(currentMetrics, isFiltered) {
            if (!isFiltered) {
                $("#metricSignals").html(metricSingleHtml(totalMetrics.signals));
                $("#metricCenters").html(metricSingleHtml(totalMetrics.centers));
                $("#metricIncidents").html(metricSingleHtml(currentView === "entradas" ? totalMetrics.activeEntries : totalMetrics.incidents));
                $("#metricMaxDays").html(metricSingleHtml(totalMetrics.maxDays, " d"));
                return;
            }

            $("#metricSignals").html(metricHtml(currentMetrics.signals, totalMetrics.signals));
            $("#metricCenters").html(metricHtml(currentMetrics.centers, totalMetrics.centers));
            $("#metricIncidents").html(metricHtml(
                currentView === "entradas" ? currentMetrics.activeEntries : currentMetrics.incidents,
                currentView === "entradas" ? totalMetrics.activeEntries : totalMetrics.incidents
            ));
            $("#metricMaxDays").html(metricHtml(currentMetrics.maxDays, totalMetrics.maxDays, " d"));
        }

        function getSavedSearches() {
            try {
                var searches = JSON.parse(localStorage.getItem(savedSearchesKey) || "[]");
                return $.isArray(searches) ? searches : [];
            } catch (error) {
                return [];
            }
        }

        function renderSavedSearches() {
            var $list = $("#savedSearches");

            $list.empty();
            $.each(getSavedSearches(), function (_, search) {
                $("<option>").attr("value", search).appendTo($list);
            });
        }

        function searchIsSaved(search) {
            var normalized = $.trim(search).toLowerCase();
            var exists = false;

            $.each(getSavedSearches(), function (_, item) {
                if (item.toLowerCase() === normalized) {
                    exists = true;
                    return false;
                }
            });

            return exists;
        }

        function updateSearchButton() {
            var search = $.trim($("#tableSearch").val());
            var $button = $("#saveSearch");

            if (!search) {
                $button.addClass("d-none");
                return;
            }

            if (searchIsSaved(search)) {
                $button.removeClass("d-none")
                    .attr("title", "Borrar busqueda guardada")
                    .text("🗑");
                return;
            }

            $button.removeClass("d-none")
                .attr("title", "Guardar busqueda")
                .text("💾");
        }

        function saveCurrentSearch() {
            var search = $.trim($("#tableSearch").val());
            var searches;

            if (!search) {
                return;
            }

            searches = $.grep(getSavedSearches(), function (item) {
                return item.toLowerCase() !== search.toLowerCase();
            });
            searches.unshift(search);
            searches = searches.slice(0, 20);
            localStorage.setItem(savedSearchesKey, JSON.stringify(searches));
            renderSavedSearches();
            updateSearchButton();
        }

        function getFilterState() {
            try {
                var state = JSON.parse(localStorage.getItem(filterStateKey) || "{}");
                return state && typeof state === "object" ? state : {};
            } catch (error) {
                return {};
            }
        }

        function saveFilterState() {
            localStorage.setItem(filterStateKey, JSON.stringify({
                search: $("#tableSearch").val(),
                age: $("#ageFilter").val(),
                sort: $("#sortMode").val()
            }));
        }

        function restoreFilterState() {
            var state = getFilterState();

            if (typeof state.search !== "undefined") {
                $("#tableSearch").val(state.search);
            }

            if (state.age && $("#ageFilter option[value=\"" + state.age + "\"]").length) {
                $("#ageFilter").val(state.age);
            }

            if (state.sort && $("#sortMode option[value=\"" + state.sort + "\"]").length) {
                $("#sortMode").val(state.sort);
            }
        }

        function deleteCurrentSearch() {
            var search = $.trim($("#tableSearch").val());

            if (!search || !searchIsSaved(search)) {
                return;
            }

            pendingDeleteSearch = search;
            $("#deleteSearchText").text(search);
            $("#deleteSearchModal").modal("show");
        }

        function confirmDeleteSearch() {
            var searches;

            if (!pendingDeleteSearch) {
                return;
            }

            searches = $.grep(getSavedSearches(), function (item) {
                return item.toLowerCase() !== pendingDeleteSearch.toLowerCase();
            });
            localStorage.setItem(savedSearchesKey, JSON.stringify(searches));
            pendingDeleteSearch = "";
            $("#deleteSearchModal").modal("hide");
            renderSavedSearches();
            updateSearchButton();
        }

        function toggleCurrentSearch() {
            if (searchIsSaved($("#tableSearch").val())) {
                deleteCurrentSearch();
                return;
            }

            saveCurrentSearch();
        }

        function compareText(a, b) {
            return String(a || "").localeCompare(String(b || ""), "es", {
                numeric: true,
                sensitivity: "base"
            });
        }

        function sortRows() {
            var mode = $("#sortMode").val();
            var $tbody = $("#plcTable tbody");
            var rows = $rows.get();

            rows.sort(function (rowA, rowB) {
                var $a = $(rowA);
                var $b = $(rowB);

                if (mode === "client_center_sensor") {
                    return compareText($a.data("client"), $b.data("client"))
                        || compareText($a.data("center"), $b.data("center"))
                        || compareText($a.data("sensor"), $b.data("sensor"));
                }

                if (mode === "time_active") {
                    return (parseInt($b.data("days"), 10) || 0) - (parseInt($a.data("days"), 10) || 0)
                        || compareText($a.data("center"), $b.data("center"))
                        || compareText($a.data("sensor"), $b.data("sensor"));
                }

                if (mode === "state_active") {
                    return (parseInt($b.data("is-active"), 10) || 0) - (parseInt($a.data("is-active"), 10) || 0)
                        || compareText($a.data("center"), $b.data("center"))
                        || compareText($a.data("sensor"), $b.data("sensor"));
                }

                return compareText($a.data("center"), $b.data("center"))
                    || compareText($a.data("sensor"), $b.data("sensor"));
            });

            $tbody.append(rows);
        }

        function xmlValue(value) {
            return $.trim(value).replace(/\s+/g, " ")
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;")
                .replace(/'/g, "&apos;");
        }

        function excelColumnName(index) {
            var name = "";
            var number = index + 1;

            while (number > 0) {
                var remainder = (number - 1) % 26;
                name = String.fromCharCode(65 + remainder) + name;
                number = Math.floor((number - 1) / 26);
            }

            return name;
        }

        function crc32(bytes) {
            var table = crc32.table;
            var crc = -1;

            if (!table) {
                table = [];
                for (var i = 0; i < 256; i++) {
                    var c = i;
                    for (var j = 0; j < 8; j++) {
                        c = (c & 1) ? (0xedb88320 ^ (c >>> 1)) : (c >>> 1);
                    }
                    table[i] = c >>> 0;
                }
                crc32.table = table;
            }

            for (var k = 0; k < bytes.length; k++) {
                crc = (crc >>> 8) ^ table[(crc ^ bytes[k]) & 0xff];
            }

            return (crc ^ -1) >>> 0;
        }

        function pushUint16(parts, value) {
            parts.push(value & 0xff, (value >>> 8) & 0xff);
        }

        function pushUint32(parts, value) {
            parts.push(value & 0xff, (value >>> 8) & 0xff, (value >>> 16) & 0xff, (value >>> 24) & 0xff);
        }

        function createZip(files) {
            var encoder = new TextEncoder();
            var fileParts = [];
            var centralParts = [];
            var offset = 0;

            $.each(files, function (_, file) {
                var nameBytes = encoder.encode(file.name);
                var dataBytes = encoder.encode(file.content);
                var crc = crc32(dataBytes);
                var local = [];

                pushUint32(local, 0x04034b50);
                pushUint16(local, 20);
                pushUint16(local, 0);
                pushUint16(local, 0);
                pushUint16(local, 0);
                pushUint16(local, 0);
                pushUint32(local, crc);
                pushUint32(local, dataBytes.length);
                pushUint32(local, dataBytes.length);
                pushUint16(local, nameBytes.length);
                pushUint16(local, 0);

                fileParts.push(new Uint8Array(local), nameBytes, dataBytes);

                var central = [];
                pushUint32(central, 0x02014b50);
                pushUint16(central, 20);
                pushUint16(central, 20);
                pushUint16(central, 0);
                pushUint16(central, 0);
                pushUint16(central, 0);
                pushUint16(central, 0);
                pushUint32(central, crc);
                pushUint32(central, dataBytes.length);
                pushUint32(central, dataBytes.length);
                pushUint16(central, nameBytes.length);
                pushUint16(central, 0);
                pushUint16(central, 0);
                pushUint16(central, 0);
                pushUint16(central, 0);
                pushUint32(central, 0);
                pushUint32(central, offset);

                centralParts.push(new Uint8Array(central), nameBytes);
                offset += local.length + nameBytes.length + dataBytes.length;
            });

            var centralSize = 0;
            $.each(centralParts, function (_, part) {
                centralSize += part.length;
            });

            var end = [];
            pushUint32(end, 0x06054b50);
            pushUint16(end, 0);
            pushUint16(end, 0);
            pushUint16(end, files.length);
            pushUint16(end, files.length);
            pushUint32(end, centralSize);
            pushUint32(end, offset);
            pushUint16(end, 0);

            return new Blob(fileParts.concat(centralParts, [new Uint8Array(end)]), {
                type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
            });
        }

        function createWorkbookBlob(rows) {
            var sheetRows = [];

            $.each(rows, function (rowIndex, row) {
                var cells = [];
                $.each(row, function (cellIndex, value) {
                    var cellRef = excelColumnName(cellIndex) + (rowIndex + 1);
                    var style = rowIndex === 0 ? " s=\"1\"" : "";
                    cells.push("<c r=\"" + cellRef + "\" t=\"inlineStr\"" + style + "><is><t>" + xmlValue(value) + "</t></is></c>");
                });
                sheetRows.push("<row r=\"" + (rowIndex + 1) + "\">" + cells.join("") + "</row>");
            });

            var xmlDeclaration = "<" + "?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>";
            var hiddenColumns = "<cols>"
                + "<col min=\"1\" max=\"1\" width=\"10\" hidden=\"1\" customWidth=\"1\"/>"
                + "<col min=\"3\" max=\"3\" width=\"14\" hidden=\"1\" customWidth=\"1\"/>"
                + "</cols>";
            var worksheet = xmlDeclaration
                + "<worksheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\">"
                + hiddenColumns
                + "<sheetData>" + sheetRows.join("") + "</sheetData></worksheet>";

            return createZip([
                {
                    name: "[Content_Types].xml",
                    content: xmlDeclaration
                        + "<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\">"
                        + "<Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/>"
                        + "<Default Extension=\"xml\" ContentType=\"application/xml\"/>"
                        + "<Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/>"
                        + "<Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>"
                        + "<Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>"
                        + "</Types>"
                },
                {
                    name: "_rels/.rels",
                    content: xmlDeclaration
                        + "<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">"
                        + "<Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/>"
                        + "</Relationships>"
                },
                {
                    name: "xl/workbook.xml",
                    content: xmlDeclaration
                        + "<workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\">"
                        + "<sheets><sheet name=\"PLCs\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>"
                },
                {
                    name: "xl/_rels/workbook.xml.rels",
                    content: xmlDeclaration
                        + "<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">"
                        + "<Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet1.xml\"/>"
                        + "<Relationship Id=\"rId2\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>"
                        + "</Relationships>"
                },
                {
                    name: "xl/styles.xml",
                    content: xmlDeclaration
                        + "<styleSheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\">"
                        + "<fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Arial\"/></font><font><b/><sz val=\"11\"/><name val=\"Arial\"/></font></fonts>"
                        + "<fills count=\"1\"><fill><patternFill patternType=\"none\"/></fill></fills>"
                        + "<borders count=\"1\"><border><left/><right/><top/><bottom/><diagonal/></border></borders>"
                        + "<cellStyleXfs count=\"1\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\"/></cellStyleXfs>"
                        + "<cellXfs count=\"2\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\"/><xf numFmtId=\"0\" fontId=\"1\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyFont=\"1\"/></cellXfs>"
                        + "</styleSheet>"
                },
                {
                    name: "xl/worksheets/sheet1.xml",
                    content: worksheet
                }
            ]);
        }

        function exportVisibleGrid() {
            var rows = [];

            rows.push($("#plcTable thead th").map(function (index) {
                var text = $(this).text();

                if (index === 2) {
                    return "Sociedad";
                }

                return text;
            }).get());

            $("#plcTable tbody tr:visible").each(function () {
                rows.push($(this).children("td").map(function () {
                    return $(this).text();
                }).get());
            });

            var blob = createWorkbookBlob(rows);
            var link = document.createElement("a");
            var today = new Date().toISOString().slice(0, 10);

            link.href = URL.createObjectURL(blob);
            link.download = "plcs_auditor_" + today + ".xlsx";
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(link.href);
        }

        function parseDateTime(value) {
            if (!value || value === "0000-00-00 00:00:00") {
                return null;
            }

            var parts = String(value).split(" ");
            var dateParts = parts[0] ? parts[0].split("-") : [];
            var timeParts = parts[1] ? parts[1].split(":") : ["0", "0", "0"];

            if (dateParts.length !== 3) {
                return null;
            }

            return new Date(
                parseInt(dateParts[0], 10),
                parseInt(dateParts[1], 10) - 1,
                parseInt(dateParts[2], 10),
                parseInt(timeParts[0] || "0", 10),
                parseInt(timeParts[1] || "0", 10),
                parseInt(timeParts[2] || "0", 10)
            );
        }

        function formatDuration(ms) {
            if (!ms || ms < 0) {
                return "0 dias, 0 horas, 0 minutos";
            }

            var totalSeconds = Math.floor(ms / 1000);
            var totalMinutes = Math.floor(totalSeconds / 60);
            var days = Math.floor(totalMinutes / 1440);
            var hours = Math.floor((totalMinutes % 1440) / 60);
            var minutes = totalMinutes % 60;

            if (totalMinutes === 0) {
                return "0 dias, 0 horas, " + totalSeconds + " segundos";
            }

            return days + " dias, " + hours + " horas, " + minutes + " minutos";
        }

        function formatComparisonPercent(duration, reference) {
            if (!reference || reference <= 0) {
                return "Sin referencia";
            }

            return Math.round((duration / reference) * 100) + "%";
        }

        function localValue(value) {
            return value === null || typeof value === "undefined" || value === "" ? "-" : value;
        }

        function localTitle(local) {
            var chain = localValue(local.cadena);

            if (chain !== "-") {
                return chain;
            }

            return localValue(local.codigo);
        }

        function yesNoValue(value) {
            if (value === null || typeof value === "undefined" || value === "") {
                return "-";
            }

            return parseInt(value, 10) ? "Si" : "No";
        }

        function spanishDateTime(value) {
            if (value === null || typeof value === "undefined" || value === "") {
                return "-";
            }

            var text = String(value);
            var match = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:\s+(\d{2}):(\d{2}))?/);

            if (!match || text.indexOf("0000-00-00") === 0) {
                return localValue(value);
            }

            return match[3] + "/" + match[2] + "/" + match[1] + (match[4] ? " " + match[4] + ":" + match[5] : "");
        }

        function renderHtmlValue($element, value) {
            if (value === null || typeof value === "undefined" || value === "") {
                $element.text("-");
                return;
            }

            $element.html(value);
            $element.find("a").attr({
                target: "_blank",
                rel: "noopener noreferrer"
            });
        }

        function resetLocalModal() {
            $localLoading.removeClass("d-none");
            $localError.addClass("d-none").text("");
            $localContent.addClass("d-none");
            $("#localCode, #localCountry, #localChain, #localActive, #localPhone1, #localPhone2, #localMail, #localAdif").text("-");
        }

        function renderLocal(local) {
            $localLoading.addClass("d-none");
            $("#localModalTitle").text("Informacion del local " + localTitle(local));
            $("#localCode").text(localValue(local.codigo));
            $("#localCountry").text(localValue(local.pais));
            $("#localChain").text(localValue(local.cadena));
            $("#localActive").text(yesNoValue(local.activo));
            $("#localPhone1").text(localValue(local.tel1));
            $("#localPhone2").text(localValue(local.tel2));
            $("#localMail").text(localValue(local.mail));
            $("#localAdif").text(yesNoValue(local.adif));
            $localContent.removeClass("d-none");
        }

        function resetIncidenceModal() {
            $incidenceLoading.removeClass("d-none");
            $incidenceError.addClass("d-none").text("");
            $incidenceContent.addClass("d-none");
            $("#incidenceCode, #incidenceState, #incidenceLocal, #incidenceChain, #incidenceStart, #incidenceExpected, #incidenceActionDate, #incidenceResolution, #incidenceFamily, #incidenceSubfamily, #incidencePriority, #incidenceProvider, #incidenceReference, #incidenceMachine, #incidenceCost, #incidenceValue, #incidenceLocation, #incidenceDescription").text("-");
            $("#incidenceActionsRows").empty();
            $("#incidenceActionsStatus").removeClass("d-none").text("Cargando acciones...");
            $("#incidenceActionsTableWrap").addClass("d-none");
        }

        function renderIncidenceActions(actions) {
            var rows = actions || [];

            $("#incidenceActionsRows").empty();
            $("#incidenceActionsStatus")
                .toggleClass("d-none", rows.length > 0)
                .text(rows.length ? "" : "Sin acciones registradas.");
            $("#incidenceActionsTableWrap").toggleClass("d-none", rows.length === 0);

            $.each(rows, function (_, action) {
                var $row = $("<tr>");

                $("<td>").text(spanishDateTime(action.fecha)).appendTo($row);
                $("<td>").text(localValue(action.usr)).appendTo($row);
                $("<td>").text(localValue(action.accion)).appendTo($row);
                renderHtmlValue($("<td>").addClass("incidence-actions-value").appendTo($row), action.valornuevo);

                $("#incidenceActionsRows").append($row);
            });
        }

        function renderIncidenceActionsError(message) {
            $("#incidenceActionsRows").empty();
            $("#incidenceActionsTableWrap").addClass("d-none");
            $("#incidenceActionsStatus").removeClass("d-none").text(message || "No se han podido cargar las acciones.");
        }

        function loadIncidenceActions(incidenceCode) {
            $("#incidenceActionsRows").empty();
            $("#incidenceActionsTableWrap").addClass("d-none");
            $("#incidenceActionsStatus").removeClass("d-none").text("Cargando acciones...");

            $.ajax({
                url: "index.php",
                method: "GET",
                dataType: "json",
                data: {
                    action: "incidence_actions",
                    codigo: incidenceCode
                }
            }).done(function (data) {
                if (!data || !data.ok) {
                    renderIncidenceActionsError((data && data.error) ? data.error : "No se han podido cargar las acciones.");
                    return;
                }

                renderIncidenceActions(data.actions || []);
            }).fail(function () {
                renderIncidenceActionsError("No se han podido cargar las acciones.");
            });
        }

        function renderIncidence(incidence) {
            var state = localValue(incidence.estado_texto);
            var provider = localValue(incidence.proveedor_n);

            if (state === "-" && localValue(incidence.estado) !== "-") {
                state = localValue(incidence.estado);
            }

            if (provider === "-" && localValue(incidence.proveedor) !== "-") {
                provider = localValue(incidence.proveedor);
            }

            $incidenceLoading.addClass("d-none");
            $("#incidenceModalTitle").text("Informacion de la incidencia " + localValue(incidence.codigo));
            $("#incidenceCode").text(localValue(incidence.codigo));
            $("#incidenceState").text(state);
            $("#incidenceLocal").text(localValue(incidence.local));
            $("#incidenceChain").text(localValue(incidence.cadena));
            $("#incidenceStart").text(spanishDateTime(incidence.fecha_inicio));
            $("#incidenceExpected").text(spanishDateTime(incidence.fecha_prevista));
            $("#incidenceActionDate").text(spanishDateTime(incidence.fecha_actuacion));
            $("#incidenceResolution").text(spanishDateTime(incidence.fecha_resolucion));
            $("#incidenceFamily").text(localValue(incidence.familia));
            $("#incidenceSubfamily").text(localValue(incidence.subfamilia));
            $("#incidencePriority").text(localValue(incidence.prioridad));
            $("#incidenceProvider").text(provider);
            $("#incidenceReference").text(localValue(incidence.referencia));
            $("#incidenceMachine").text(localValue(incidence.maquina));
            $("#incidenceCost").text(localValue(incidence.coste));
            $("#incidenceValue").text(localValue(incidence.valor));
            renderHtmlValue($("#incidenceLocation"), incidence.localizacion);
            renderHtmlValue($("#incidenceDescription"), incidence.descripcion);
            $incidenceContent.removeClass("d-none");
        }

        function eventDurationMs(event, now) {
            var start = parseDateTime(event.inicio);
            var end = event.cierre ? parseDateTime(event.cierre) : now;

            if (!start || !end || end < start) {
                return 0;
            }

            return Math.max(1000, end.getTime() - start.getTime());
        }

        function calculateHistoryStats(events) {
            var now = new Date();
            var sixMonthsAgo = new Date(now.getTime());
            var oneYearAgo = new Date(now.getTime());
            var durations = [];
            var sixMonths = 0;
            var year = 0;
            var currentOpenDuration = 0;

            sixMonthsAgo.setMonth(sixMonthsAgo.getMonth() - 6);
            oneYearAgo.setFullYear(oneYearAgo.getFullYear() - 1);

            $.each(events, function (_, event) {
                var start = parseDateTime(event.inicio);
                var end = event.cierre ? parseDateTime(event.cierre) : null;

                if (!start) {
                    return;
                }

                if (start >= sixMonthsAgo) {
                    sixMonths++;
                }

                if (start >= oneYearAgo) {
                    year++;
                }

                if (event.estado !== "Abierto" && end && end > start) {
                    durations.push(end.getTime() - start.getTime());
                }

                if (event.estado === "Abierto" && !event.cierre) {
                    currentOpenDuration = Math.max(currentOpenDuration, eventDurationMs(event, now));
                }
            });

            durations.sort(function (a, b) {
                return a - b;
            });

            var totalDuration = 0;
            $.each(durations, function (_, duration) {
                totalDuration += duration;
            });

            return {
                total: events.length,
                sixMonths: sixMonths,
                year: year,
                minText: durations.length ? formatDuration(durations[0]) : "-",
                maxText: durations.length ? formatDuration(durations[durations.length - 1]) : "-",
                avgText: durations.length ? formatDuration(totalDuration / durations.length) : "-",
                avgMs: durations.length ? totalDuration / durations.length : 0,
                currentOpenMs: currentOpenDuration
            };
        }

        function renderHistoryStats(events) {
            var stats = calculateHistoryStats(events);

            $("#statTotal").text(stats.total);
            $("#statSixMonths").text(stats.sixMonths);
            $("#statYear").text(stats.year);
            $("#statMax").text(stats.maxText);
            $("#statMin").text(stats.minText);
            $("#statAvg").text(stats.avgText);
        }

        function renderIncidentChart(events) {
            var now = new Date();
            var stats = calculateHistoryStats(events);
            var chartEvents = [];
            var minTime = null;
            var maxTime = null;
            var maxDuration = 1000;
            var width = 1000;
            var height = 150;
            var left = 34;
            var right = 18;
            var top = 18;
            var bottom = 26;
            var baseline = height - bottom;
            var plotWidth = width - left - right;
            var plotHeight = baseline - top;

            $historyChart.empty();

            $.each(events, function (_, event) {
                var start = parseDateTime(event.inicio);
                var duration = eventDurationMs(event, now);

                if (!start) {
                    return;
                }

                chartEvents.push({
                    event: event,
                    start: start,
                    duration: duration
                });

                if (minTime === null || start.getTime() < minTime) {
                    minTime = start.getTime();
                }

                if (maxTime === null || start.getTime() > maxTime) {
                    maxTime = start.getTime();
                }

                if (duration > maxDuration) {
                    maxDuration = duration;
                }
            });

            if (!chartEvents.length) {
                $historyChart.html("<div class=\"history-chart-empty\">Sin datos para dibujar la grafica.</div>");
                return;
            }

            chartEvents.sort(function (a, b) {
                return a.start.getTime() - b.start.getTime();
            });

            if (minTime === maxTime) {
                minTime = minTime - 3600000;
                maxTime = maxTime + 3600000;
            }

            var maxLog = Math.log(maxDuration + 1);
            var svg = "";
            svg += "<svg viewBox=\"0 0 " + width + " " + height + "\" role=\"img\" aria-label=\"Grafica de duracion de incidentes\">";
            svg += "<line x1=\"" + left + "\" y1=\"" + baseline + "\" x2=\"" + (width - right) + "\" y2=\"" + baseline + "\" stroke=\"#cfd8e5\" stroke-width=\"1\" />";
            svg += "<line x1=\"" + left + "\" y1=\"" + top + "\" x2=\"" + left + "\" y2=\"" + baseline + "\" stroke=\"#e4eaf2\" stroke-width=\"1\" />";

            $.each(chartEvents, function (_, item) {
                var range = maxTime - minTime;
                var x = left + ((item.start.getTime() - minTime) / range) * plotWidth;
                var normalized = Math.log(item.duration + 1) / maxLog;
                var peakHeight = Math.max(8, normalized * plotHeight);
                var y = baseline - peakHeight;
                var durationWeight = item.duration / maxDuration;
                var strokeWidth = 1.5 + Math.pow(durationWeight, 0.65) * 20.5;
                var color = item.event.estado === "Abierto" ? "#c83232" : "#0b5cad";
                var opacity = item.event.estado === "Abierto" ? "0.95" : "0.78";
                var closeText = item.event.cierre ? item.event.cierre : "Abierto";
                var tooltip = ""
                    + "<strong>" + escapeHtml(item.event.estado) + "</strong>"
                    + "Inicio: " + escapeHtml(item.event.inicio) + "<br>"
                    + "Cierre: " + escapeHtml(closeText) + "<br>"
                    + "Duracion: " + escapeHtml(item.event.duracion) + "<br>"
                    + "Vs media resolucion: " + escapeHtml(formatComparisonPercent(item.duration, stats.avgMs)) + "<br>"
                    + "Vs abierto actual: " + escapeHtml(formatComparisonPercent(item.duration, stats.currentOpenMs)) + "<br>"
                    + "Usuario activacion: " + escapeHtml(item.event.usuario_inicio || "") + "<br>"
                    + "Usuario normalizacion: " + escapeHtml(item.event.usuario_cierre || "");

                svg += "<line class=\"incident-peak\" data-tooltip=\"" + escapeHtml(tooltip) + "\" x1=\"" + x.toFixed(2) + "\" y1=\"" + baseline + "\" x2=\"" + x.toFixed(2) + "\" y2=\"" + y.toFixed(2) + "\" stroke=\"" + color + "\" stroke-width=\"" + strokeWidth.toFixed(2) + "\" stroke-linecap=\"round\" opacity=\"" + opacity + "\">";
                svg += "<title>" + escapeHtml(item.event.estado + " | " + item.event.inicio + " - " + closeText + " | " + item.event.duracion) + "</title>";
                svg += "</line>";
                svg += "<circle class=\"incident-peak\" data-tooltip=\"" + escapeHtml(tooltip) + "\" cx=\"" + x.toFixed(2) + "\" cy=\"" + y.toFixed(2) + "\" r=\"" + Math.max(2.5, strokeWidth / 2).toFixed(2) + "\" fill=\"" + color + "\" opacity=\"" + opacity + "\" />";
            });

            svg += "<text x=\"" + left + "\" y=\"" + (height - 7) + "\" fill=\"#667085\" font-size=\"11\">" + escapeHtml(chartEvents[0].event.inicio || "") + "</text>";
            svg += "<text x=\"" + (width - right) + "\" y=\"" + (height - 7) + "\" fill=\"#667085\" font-size=\"11\" text-anchor=\"end\">" + escapeHtml(chartEvents[chartEvents.length - 1].event.inicio || "") + "</text>";
            svg += "<text x=\"" + (width - right) + "\" y=\"14\" fill=\"#667085\" font-size=\"11\" text-anchor=\"end\">altura/grosor = duracion</text>";
            svg += "</svg>";

            $historyChart.html(svg);
        }

        $historyChart.on("mousemove", ".incident-peak", function (event) {
            var $chartBox = $(".history-chart");
            var chartOffset = $chartBox.offset();
            var tooltipHtml = $(this).data("tooltip") || "";
            var left = event.pageX - chartOffset.left + 12;
            var top = event.pageY - chartOffset.top - 12;
            var maxLeft = $chartBox.outerWidth() - 370;

            if (left > maxLeft) {
                left = Math.max(8, event.pageX - chartOffset.left - 372);
            }

            if (top < 8) {
                top = 8;
            }

            $historyChartTooltip
                .html(tooltipHtml)
                .css({
                    left: left,
                    top: top
                })
                .show();
        });

        $historyChart.on("mouseleave", ".incident-peak", function () {
            $historyChartTooltip.hide();
        });

        function applyFilters() {
            var searchTerms = $("#tableSearch").val().toLowerCase().split(/\s+/);
            var minDays = parseInt($("#ageFilter").val(), 10);
            var visible = 0;
            var positiveTerms = [];
            var negativeTerms = [];

            $.each(searchTerms, function (_, term) {
                if (!term) {
                    return;
                }

                if (term.charAt(0) === "!" && term.length > 1) {
                    negativeTerms.push(term.substr(1));
                    return;
                }

                positiveTerms.push(term);
            });
            var isFiltered = positiveTerms.length > 0 || negativeTerms.length > 0 || !!minDays;

            $rows.each(function () {
                var $row = $(this);
                var rowText = $row.text().toLowerCase();
                var days = parseInt($row.data("days"), 10) || 0;
                var matchesPositive = true;
                var matchesNegative = true;

                $.each(positiveTerms, function (_, term) {
                    if (rowText.indexOf(term) === -1) {
                        matchesPositive = false;
                        return false;
                    }
                });

                $.each(negativeTerms, function (_, term) {
                    if (rowText.indexOf(term) !== -1) {
                        matchesNegative = false;
                        return false;
                    }
                });

                var matchesAge = !minDays || days >= minDays;
                var show = matchesPositive && matchesNegative && matchesAge;

                $row.toggle(show);
                if (show) {
                    visible++;
                }
            });

            $emptyState.toggleClass("d-none", visible > 0);
            updateDashboardMetrics(calculateTableMetrics($rows.filter(":visible")), isFiltered);
        }

        $("#tableSearch").on("input", function () {
            saveFilterState();
            applyFilters();
            updateSearchButton();
        });
        $("#tableSearch").on("dblclick", function () {
            renderSavedSearches();
            updateSearchButton();
            $(this).focus();
        });
        $("#saveSearch").on("click", toggleCurrentSearch);
        $("#confirmDeleteSearch").on("click", confirmDeleteSearch);
        $("#deleteSearchModal").on("hidden.bs.modal", function () {
            pendingDeleteSearch = "";
        });
        $("#ageFilter").on("change", function () {
            saveFilterState();
            applyFilters();
        });
        $("#sortMode").on("change", function () {
            sortRows();
            saveFilterState();
        });
        $("#clearFilters").on("click", function () {
            $("#tableSearch").val("");
            $("#ageFilter").val("0");
            $("#sortMode").val("center_sensor");
            sortRows();
            saveFilterState();
            applyFilters();
            updateSearchButton();
        });
        $("#exportGrid").on("click", exportVisibleGrid);
        renderSavedSearches();
        restoreFilterState();
        updateSearchButton();
        sortRows();
        applyFilters();

        function resetHistoryModal() {
            $historyLoading.removeClass("d-none");
            $historyError.addClass("d-none").text("");
            $historyContent.addClass("d-none");
            $historyEmpty.addClass("d-none");
            $historyRows.empty();
            $("#historySensorCenter").text("");
            $("#historySensorChain").text("");
            $("#historySensorLogic").text("");
            $("#historySensorState").text("");
            $("#historySensorDescription").text("");
            $("#historyCurrentDuration").removeClass("is-critical").text("-");
            $("#historyCopyStatus").text("");
            $historyChart.empty();
            currentHistoryData = null;
        }

        function renderHistory(data) {
            var sensor = data.sensor || {};
            var events = data.events || [];
            var stats = calculateHistoryStats(events);
            currentHistoryData = data;

            $historyLoading.addClass("d-none");
            $("#historySensorCenter").text(sensor.centro || "");
            $("#historySensorChain").text(sensor.cadena || "");
            $("#historySensorLogic").text(sensor.logica || "");
            $("#historySensorState").text(sensor.estado || "");
            $("#historySensorDescription").text(sensor.descripcion || "");
            $("#historyCurrentDuration")
                .toggleClass("is-critical", stats.currentOpenMs > 172800000)
                .text(stats.currentOpenMs ? formatDuration(stats.currentOpenMs) : "Sin incidente abierto");
            renderHistoryStats(events);
            renderIncidentChart(events);

            if (!events.length) {
                $historyEmpty.removeClass("d-none");
                return;
            }

            $.each(events, function (_, event) {
                var statusClass = event.estado === "Abierto" ? "status-open" : "status-closed";
                var closeText = event.cierre ? event.cierre : "Abierto";
                var rowHtml = ""
                    + "<tr>"
                    + "<td><span class=\"" + statusClass + "\">" + escapeHtml(event.estado) + "</span></td>"
                    + "<td>" + escapeHtml(event.inicio) + "</td>"
                    + "<td>" + escapeHtml(closeText) + "</td>"
                    + "<td>" + escapeHtml(event.duracion) + "</td>"
                    + "<td>" + escapeHtml(event.usuario_inicio) + "</td>"
                    + "<td>" + escapeHtml(event.usuario_cierre) + "</td>"
                    + "</tr>";

                $historyRows.append(rowHtml);
            });

            $historyContent.removeClass("d-none");
        }

        function buildHistoryText() {
            if (!currentHistoryData || !currentHistoryData.sensor) {
                return "";
            }

            var sensor = currentHistoryData.sensor;
            var events = currentHistoryData.events || [];
            var lines = [];

            lines.push("Historico de activaciones PLC");
            lines.push("");
            lines.push("Sensor: " + (sensor.sensor || ""));
            lines.push("ID sensor: " + (sensor.id || ""));
            lines.push("Centro: " + (sensor.centro || ""));
            lines.push("Cadena: " + (sensor.cadena || ""));
            lines.push("Logica: " + (sensor.logica || ""));
            lines.push("Estado actual: " + (sensor.estado || ""));
            lines.push("Descripcion: " + (sensor.descripcion || ""));
            lines.push("");
            var stats = calculateHistoryStats(events);
            lines.push("Estadisticas");
            lines.push("Casos totales: " + stats.total);
            lines.push("Casos ultimos 6 meses: " + stats.sixMonths);
            lines.push("Casos ultimo ano: " + stats.year);
            lines.push("Tiempo maximo cerrado: " + stats.maxText);
            lines.push("Tiempo minimo cerrado: " + stats.minText);
            lines.push("Tiempo promedio cerrado: " + stats.avgText);
            lines.push("");
            lines.push("Estado\tInicio evento\tCierre evento\tDuracion\tUsuario activacion\tUsuario normalizacion");

            if (!events.length) {
                lines.push("Sin activaciones historicas registradas");
            } else {
                $.each(events, function (_, event) {
                    lines.push([
                        event.estado || "",
                        event.inicio || "",
                        event.cierre || "Abierto",
                        event.duracion || "",
                        event.usuario_inicio || "",
                        event.usuario_cierre || ""
                    ].join("\t"));
                });
            }

            return lines.join("\n");
        }

        function fallbackCopyText(text) {
            var $textarea = $("<textarea>")
                .val(text)
                .css({
                    position: "fixed",
                    top: "-1000px",
                    left: "-1000px"
                })
                .appendTo("body");

            $textarea[0].select();
            document.execCommand("copy");
            $textarea.remove();
        }

        function showCopyStatus(message) {
            $("#historyCopyStatus").text(message);
            window.setTimeout(function () {
                $("#historyCopyStatus").text("");
            }, 2500);
        }

        $("#copyHistory").on("click", function () {
            var text = buildHistoryText();

            if (!text) {
                showCopyStatus("No hay datos para copiar.");
                return;
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function () {
                    showCopyStatus("Copiado.");
                }, function () {
                    fallbackCopyText(text);
                    showCopyStatus("Copiado.");
                });
            } else {
                fallbackCopyText(text);
                showCopyStatus("Copiado.");
            }
        });

        $(".center-cell").on("dblclick", function () {
            var centerCode = $(this).data("center-code");

            resetLocalModal();
            $("#localModalTitle").text("Informacion del local " + centerCode);
            $localModal.modal("show");

            $.ajax({
                url: "index.php",
                method: "GET",
                dataType: "json",
                data: {
                    action: "local",
                    codigo: centerCode
                }
            }).done(function (data) {
                if (!data || !data.ok) {
                    $localLoading.addClass("d-none");
                    $localError.removeClass("d-none").text((data && data.error) ? data.error : "No se ha podido cargar el local.");
                    return;
                }

                renderLocal(data.local || {});
            }).fail(function () {
                $localLoading.addClass("d-none");
                $localError.removeClass("d-none").text("No se ha podido cargar el local.");
            });
        });

        $(".incidence-cell").on("dblclick", function () {
            var incidenceCode = $(this).data("incidence-code");

            resetIncidenceModal();
            $("#incidenceModalTitle").text("Informacion de la incidencia " + incidenceCode);
            $incidenceModal.modal("show");

            $.ajax({
                url: "index.php",
                method: "GET",
                dataType: "json",
                data: {
                    action: "incidence",
                    codigo: incidenceCode
                }
            }).done(function (data) {
                if (!data || !data.ok) {
                    $incidenceLoading.addClass("d-none");
                    $incidenceError.removeClass("d-none").text((data && data.error) ? data.error : "No se ha podido cargar la incidencia.");
                    return;
                }

                renderIncidence(data.incidence || {});
                loadIncidenceActions(incidenceCode);
            }).fail(function () {
                $incidenceLoading.addClass("d-none");
                $incidenceError.removeClass("d-none").text("No se ha podido cargar la incidencia.");
            });
        });

        $(".sensor-cell").on("dblclick", function () {
            var sensorId = $(this).data("sensor-id");
            var sensorName = $(this).data("sensor-name");

            resetHistoryModal();
            $("#historyModalTitle").text("Historico del sensor " + sensorName);
            $historyModal.modal("show");

            $.ajax({
                url: "index.php",
                method: "GET",
                dataType: "json",
                data: {
                    action: "history",
                    sensor_id: sensorId
                }
            }).done(function (data) {
                if (!data || !data.ok) {
                    $historyLoading.addClass("d-none");
                    $historyError.removeClass("d-none").text((data && data.error) ? data.error : "No se ha podido cargar el historico.");
                    return;
                }

                renderHistory(data);
            }).fail(function () {
                $historyLoading.addClass("d-none");
                $historyError.removeClass("d-none").text("No se ha podido cargar el historico.");
            });
        });
    });
</script>
</body>
</html>
