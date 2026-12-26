<?php
/** @var App\Core\Router $router */

use App\Controllers\Api\LicenseApiController;
use App\Controllers\Api\SecurityApiController;
use App\Controllers\Api\SupportApiController;

$router->get('/api/v1/health', [LicenseApiController::class, 'health']);
$router->post('/api/v1/license/activate', [LicenseApiController::class, 'activate']);
$router->post('/api/v1/license/validate', [LicenseApiController::class, 'validateLicense']);
$router->post('/api/v1/installation/heartbeat', [LicenseApiController::class, 'heartbeat']);
$router->post('/api/v1/installation/backup-report', [LicenseApiController::class, 'backupReport']);
// Alias lama (plural) untuk klien versi sebelumnya.
$router->post('/api/v1/installations/heartbeat', [LicenseApiController::class, 'heartbeat']);
$router->post('/api/v1/installations/backup-report', [LicenseApiController::class, 'backupReport']);
$router->post('/api/v1/security/report', [SecurityApiController::class, 'report']);
$router->post('/api/v1/installation/security-report', [SecurityApiController::class, 'report']);
$router->get('/api/v1/packages', [LicenseApiController::class, 'packages']);
$router->get('/api/v1/package/config', [LicenseApiController::class, 'packageConfig']);
$router->get('/api/v1/license/token', [LicenseApiController::class, 'licenseToken']);
$router->get('/api/v1/update/policy', [LicenseApiController::class, 'updatePolicy']);
$router->post('/api/v1/features/sync', [LicenseApiController::class, 'syncFeatures']);
$router->get('/api/v1/support/tickets', [SupportApiController::class, 'tickets']);
$router->post('/api/v1/support/tickets', [SupportApiController::class, 'createTicket']);
$router->get('/api/v1/support/tickets/{id}', [SupportApiController::class, 'ticketThread']);
$router->get('/api/v1/support/feature-requests', [SupportApiController::class, 'featureRequests']);
$router->post('/api/v1/support/feature-requests', [SupportApiController::class, 'createFeatureRequest']);
$router->get('/api/v1/release/latest', [LicenseApiController::class, 'latestRelease']);
$router->get('/api/v1/release/download/{id}', [LicenseApiController::class, 'download']);
$router->post('/api/v1/update/report', [LicenseApiController::class, 'reportUpdate']);
