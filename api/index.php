<?php
declare(strict_types=1);

// Autoload
$base = __DIR__;
require $base . '/config/database.php';
require $base . '/helpers/Response.php';
require $base . '/helpers/Validation.php';
require $base . '/middleware/Auth.php';
require $base . '/controllers/DataController.php';
require $base . '/controllers/StationController.php';
require $base . '/controllers/SensorController.php';
require $base . '/controllers/MeasurementController.php';
require $base . '/controllers/SettingsController.php';
require $base . '/controllers/ApiKeyController.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: X-API-Key, Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Pfad normalisieren: /api/stations/5/settings → ['stations', '5', 'settings']
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri    = preg_replace('#^/api/?#', '', $uri);
$uri    = trim($uri, '/');
$parts  = $uri === '' ? [] : explode('/', $uri);
$method = $_SERVER['REQUEST_METHOD'];

// Hilfsfunktion: positiven Int aus Pfadsegment lesen
$intSegment = static function (array $parts, int $index): int {
    $val = $parts[$index] ?? null;
    if (!Validation::isPositiveInt($val)) {
        Response::error('INVALID_ID', 'URL segment must be a positive integer.', 400);
    }
    return (int)$val;
};

try {
    $auth = Auth::resolve();

    // POST /api/data
    if ($method === 'POST' && $parts === ['data']) {
        (new DataController())->create($auth);
    }

    // GET /api/measurements
    elseif ($method === 'GET' && $parts === ['measurements']) {
        (new MeasurementController())->index($auth);
    }

    // /api/stations[/{id}[/settings]]
    elseif ($parts[0] === 'stations') {
        $stationCtrl  = new StationController();
        $settingsCtrl = new SettingsController();

        if (count($parts) === 1) {
            match ($method) {
                'GET'  => $stationCtrl->index($auth),
                'POST' => $stationCtrl->create($auth),
                default => Response::error('METHOD_NOT_ALLOWED', 'Method not allowed.', 405),
            };
        } elseif (count($parts) === 2) {
            $id = $intSegment($parts, 1);
            match ($method) {
                'GET'    => $stationCtrl->show($auth, $id),
                'PUT'    => $stationCtrl->update($auth, $id),
                'DELETE' => $stationCtrl->delete($auth, $id),
                default  => Response::error('METHOD_NOT_ALLOWED', 'Method not allowed.', 405),
            };
        } elseif (count($parts) === 3 && $parts[2] === 'settings') {
            $id = $intSegment($parts, 1);
            match ($method) {
                'GET' => $settingsCtrl->index($auth, $id),
                'PUT' => $settingsCtrl->update($auth, $id),
                default => Response::error('METHOD_NOT_ALLOWED', 'Method not allowed.', 405),
            };
        } else {
            Response::notFound();
        }
    }

    // /api/sensors[/{id}]
    elseif ($parts[0] === 'sensors') {
        $ctrl = new SensorController();

        if (count($parts) === 1) {
            match ($method) {
                'GET'  => $ctrl->index($auth),
                'POST' => $ctrl->create($auth),
                default => Response::error('METHOD_NOT_ALLOWED', 'Method not allowed.', 405),
            };
        } elseif (count($parts) === 2) {
            $id = $intSegment($parts, 1);
            match ($method) {
                'PUT'    => $ctrl->update($auth, $id),
                'DELETE' => $ctrl->delete($auth, $id),
                default  => Response::error('METHOD_NOT_ALLOWED', 'Method not allowed.', 405),
            };
        } else {
            Response::notFound();
        }
    }

    // /api/api-keys[/{id}]
    elseif ($parts[0] === 'api-keys') {
        $ctrl = new ApiKeyController();

        if (count($parts) === 1) {
            match ($method) {
                'GET'  => $ctrl->index($auth),
                'POST' => $ctrl->create($auth),
                default => Response::error('METHOD_NOT_ALLOWED', 'Method not allowed.', 405),
            };
        } elseif (count($parts) === 2) {
            $id = $intSegment($parts, 1);
            match ($method) {
                'DELETE' => $ctrl->delete($auth, $id),
                default  => Response::error('METHOD_NOT_ALLOWED', 'Method not allowed.', 405),
            };
        } else {
            Response::notFound();
        }
    }

    else {
        Response::notFound('Endpoint not found.');
    }

} catch (PDOException $e) {
    Response::error('DB_ERROR', 'A database error occurred.', 500);
}
