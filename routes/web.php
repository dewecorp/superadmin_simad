<?php
/** @var App\Core\Router $router */

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\FeatureRequestController;
use App\Controllers\FeatureRegistryController;
use App\Controllers\FinanceController;
use App\Controllers\InstallController;
use App\Controllers\FoundationController;
use App\Controllers\InstitutionController;
use App\Controllers\LicenseController;
use App\Controllers\MonitoringController;
use App\Controllers\NotificationController;
use App\Controllers\PackageController;
use App\Controllers\ProductController;
use App\Controllers\PromoController;
use App\Controllers\RecoveryController;
use App\Controllers\ReportController;
use App\Controllers\SettingController;
use App\Controllers\SubscriptionController;
use App\Controllers\SystemUpdateController;
use App\Controllers\TicketController;
use App\Controllers\UpdateController;

// Web installer (no database required)
$router->get('/install', [InstallController::class, 'show']);
$router->post('/install', [InstallController::class, 'store']);

// Authentication / first-run setup
$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth']);
$router->get('/setup', [AuthController::class, 'showSetup'], ['guest']);
$router->post('/setup', [AuthController::class, 'setup'], ['guest']);
$router->get('/recover', [RecoveryController::class, 'show'], ['guest']);
$router->post('/recover', [RecoveryController::class, 'reset'], ['guest']);
$router->get('/', [DashboardController::class, 'index'], ['auth', 'permission:dashboard.view']);
$router->get('/dashboard', [DashboardController::class, 'index'], ['auth', 'permission:dashboard.view']);

// Customers
$router->get('/customers/contacts', [CustomerController::class, 'contacts'], ['auth', 'permission:customers.view']);
$router->get('/customers/activity', [CustomerController::class, 'activity'], ['auth', 'permission:customers.view']);
$router->get('/customers/export', [CustomerController::class, 'export'], ['auth', 'permission:customers.export']);
$router->get('/customers', [CustomerController::class, 'index'], ['auth', 'permission:customers.view']);
$router->post('/customers', [CustomerController::class, 'store'], ['auth', 'permission:customers.create']);
$router->get('/customers/{id}', [CustomerController::class, 'show'], ['auth', 'permission:customers.view']);
$router->post('/customers/{id}/update', [CustomerController::class, 'update'], ['auth', 'permission:customers.update']);
$router->post('/customers/{id}/toggle', [CustomerController::class, 'toggle'], ['auth', 'permission:customers.update']);
$router->post('/customers/{id}/delete', [CustomerController::class, 'destroy'], ['auth', 'permission:customers.delete']);

// Foundations and institutions
$router->get('/foundations', [FoundationController::class, 'index'], ['auth', 'permission:foundations.view']);
$router->post('/foundations', [FoundationController::class, 'store'], ['auth', 'permission:foundations.manage']);
$router->get('/foundations/{id}', [FoundationController::class, 'show'], ['auth', 'permission:foundations.view']);
$router->post('/foundations/{id}/update', [FoundationController::class, 'update'], ['auth', 'permission:foundations.manage']);
$router->post('/foundations/{id}/institutions', [FoundationController::class, 'attachInstitution'], ['auth', 'permission:foundations.manage']);
$router->post('/foundations/{id}/institutions/{institutionId}/detach', [FoundationController::class, 'detachInstitution'], ['auth', 'permission:foundations.manage']);
$router->get('/institutions', [InstitutionController::class, 'index'], ['auth', 'permission:foundations.view']);
$router->post('/institutions', [InstitutionController::class, 'store'], ['auth', 'permission:foundations.manage']);
$router->post('/institutions/{id}/update', [InstitutionController::class, 'update'], ['auth', 'permission:foundations.manage']);

// Products and packages
$router->get('/products', [ProductController::class, 'index'], ['auth', 'permission:products.view']);
$router->post('/products', [ProductController::class, 'store'], ['auth', 'permission:products.manage']);
$router->post('/products/{id}/update', [ProductController::class, 'update'], ['auth', 'permission:products.manage']);
$router->post('/products/{id}/delete', [ProductController::class, 'destroy'], ['auth', 'permission:products.manage']);
$router->get('/packages', [PackageController::class, 'index'], ['auth', 'permission:products.view']);
$router->get('/packages/export', [PackageController::class, 'export'], ['auth', 'permission:products.view']);
$router->get('/packages/print', [PackageController::class, 'printView'], ['auth', 'permission:products.view']);
$router->post('/packages', [PackageController::class, 'store'], ['auth', 'permission:products.manage']);
$router->post('/packages/{id}/update', [PackageController::class, 'update'], ['auth', 'permission:products.manage']);
$router->post('/packages/{id}/delete', [PackageController::class, 'destroy'], ['auth', 'permission:products.manage']);

// Feature registry and dynamic package configuration
$router->get('/feature-registry', [FeatureRegistryController::class, 'index'], ['auth', 'permission:catalog.view']);
$router->get('/feature-registry/versions', [FeatureRegistryController::class, 'versions'], ['auth', 'permission:catalog.view']);
$router->post('/feature-registry/request-sync', [FeatureRegistryController::class, 'requestSync'], ['auth', 'permission:catalog.sync']);
$router->post('/feature-registry/activate-all', [FeatureRegistryController::class, 'activateAll'], ['auth', 'permission:catalog.manage']);
$router->post('/feature-registry/{id}/status', [FeatureRegistryController::class, 'setStatus'], ['auth', 'permission:catalog.manage']);

// Licenses
$router->get('/licenses', [LicenseController::class, 'index'], ['auth', 'permission:licenses.view']);
$router->post('/licenses', [LicenseController::class, 'store'], ['auth', 'permission:licenses.manage']);
$router->get('/licenses/{id}', [LicenseController::class, 'show'], ['auth', 'permission:licenses.view']);
$router->post('/licenses/{id}/update', [LicenseController::class, 'update'], ['auth', 'permission:licenses.manage']);
$router->post('/licenses/{id}/regenerate-token', [LicenseController::class, 'regenerateToken'], ['auth', 'permission:licenses.manage']);
$router->post('/licenses/{id}/update-entitlement', [LicenseController::class, 'updateEntitlement'], ['auth', 'permission:licenses.manage']);
$router->post('/licenses/{id}/issue-token', [LicenseController::class, 'issueToken'], ['auth', 'permission:licenses.manage']);
$router->post('/licenses/{id}/features/{grantId}/revoke', [LicenseController::class, 'revokeFeature'], ['auth', 'permission:licenses.manage']);
$router->post('/licenses/{id}/perpetual-upgrade', [LicenseController::class, 'upgradePerpetual'], ['auth', 'permission:licenses.manage']);
$router->post('/licenses/{id}/validate', [LicenseController::class, 'validateNow'], ['auth', 'permission:licenses.validate']);
$router->post('/licenses/{id}/extend', [LicenseController::class, 'extend'], ['auth', 'permission:licenses.manage']);
$router->post('/licenses/{id}/status', [LicenseController::class, 'changeStatus'], ['auth', 'permission:licenses.manage']);
$router->post('/licenses/{id}/transfer', [LicenseController::class, 'transfer'], ['auth', 'permission:licenses.manage']);

// Subscriptions
$router->get('/subscriptions', [SubscriptionController::class, 'index'], ['auth', 'permission:subscriptions.view']);
$router->post('/subscriptions', [SubscriptionController::class, 'store'], ['auth', 'permission:subscriptions.manage']);
$router->post('/subscriptions/{id}/renew', [SubscriptionController::class, 'renew'], ['auth', 'permission:subscriptions.manage']);
$router->post('/subscriptions/{id}/change-package', [SubscriptionController::class, 'changePackage'], ['auth', 'permission:subscriptions.manage']);
$router->post('/subscriptions/{id}/stop', [SubscriptionController::class, 'stop'], ['auth', 'permission:subscriptions.manage']);

// Finance
$router->get('/finance/invoices', [FinanceController::class, 'invoices'], ['auth', 'permission:finance.view']);
$router->post('/finance/invoices', [FinanceController::class, 'storeInvoice'], ['auth', 'permission:finance.manage']);
$router->get('/finance/invoices/{id}', [FinanceController::class, 'showInvoice'], ['auth', 'permission:finance.view']);
$router->get('/finance/invoices/{id}/print', [FinanceController::class, 'printInvoice'], ['auth', 'permission:finance.view']);
$router->post('/finance/invoices/{id}/payment', [FinanceController::class, 'storePayment'], ['auth', 'permission:finance.manage']);
$router->post('/finance/invoices/{id}/cancel', [FinanceController::class, 'cancelInvoice'], ['auth', 'permission:finance.manage']);
$router->post('/finance/invoices/{id}/update', [FinanceController::class, 'updateInvoice'], ['auth', 'permission:finance.manage']);
$router->post('/finance/invoices/{id}/delete', [FinanceController::class, 'destroyInvoice'], ['auth', 'permission:finance.manage']);
$router->get('/finance/payments', [FinanceController::class, 'payments'], ['auth', 'permission:finance.view']);
$router->post('/finance/payments/{id}/update', [FinanceController::class, 'updatePayment'], ['auth', 'permission:finance.manage']);
$router->post('/finance/payments/{id}/delete', [FinanceController::class, 'destroyPayment'], ['auth', 'permission:finance.manage']);
$router->post('/finance/payments/{id}/verify', [FinanceController::class, 'verifyPayment'], ['auth', 'permission:finance.verify']);
$router->post('/finance/payments/{id}/reject', [FinanceController::class, 'rejectPayment'], ['auth', 'permission:finance.verify']);
$router->get('/finance/proofs/{id}', [FinanceController::class, 'serveProof'], ['auth', 'permission:finance.view']);
$router->get('/finance/revenue', [FinanceController::class, 'revenue'], ['auth', 'permission:finance.view']);
$router->get('/finance/arrears', [FinanceController::class, 'arrears'], ['auth', 'permission:finance.view']);

// Support tickets
$router->get('/support/tickets', [TicketController::class, 'index'], ['auth', 'permission:tickets.view']);
$router->get('/support/tickets/{id}', [TicketController::class, 'show'], ['auth', 'permission:tickets.view']);
$router->post('/support/tickets/{id}/reply', [TicketController::class, 'reply'], ['auth', 'permission:tickets.manage']);
$router->post('/support/tickets/{id}/status', [TicketController::class, 'changeStatus'], ['auth', 'permission:tickets.manage']);
$router->post('/support/tickets/{id}/assign', [TicketController::class, 'assign'], ['auth', 'permission:tickets.manage']);
$router->post('/support/tickets/{id}/rate', [TicketController::class, 'rate'], ['auth', 'permission:tickets.manage']);
$router->post('/support/tickets/{id}/delete', [TicketController::class, 'destroy'], ['auth', 'permission:tickets.manage']);
$router->get('/support/attachments/{id}', [TicketController::class, 'serveAttachment'], ['auth', 'permission:tickets.view']);

// Feature / custom requests
$router->get('/features', [FeatureRequestController::class, 'index'], ['auth', 'permission:features.view']);
$router->get('/features/{id}', [FeatureRequestController::class, 'show'], ['auth', 'permission:features.view']);
$router->post('/features/{id}/update', [FeatureRequestController::class, 'update'], ['auth', 'permission:features.manage']);
$router->post('/features/{id}/grant', [FeatureRequestController::class, 'grantFeature'], ['auth', 'permission:features.manage']);
$router->post('/features/{id}/delete', [FeatureRequestController::class, 'destroy'], ['auth', 'permission:features.manage']);

// Releases / updates
$router->get('/updates', [UpdateController::class, 'index'], ['auth', 'permission:releases.view']);
$router->post('/updates/refresh', [UpdateController::class, 'refresh'], ['auth', 'permission:releases.manage']);
$router->post('/updates/import', [UpdateController::class, 'import'], ['auth', 'permission:releases.manage']);
$router->post('/updates/bulk-delete', [UpdateController::class, 'bulkDestroy'], ['auth', 'permission:releases.manage']);
$router->get('/updates/progress/{op}', [UpdateController::class, 'progress'], ['auth', 'permission:releases.view']);
$router->get('/updates/deployments', [UpdateController::class, 'deployments'], ['auth', 'permission:releases.view']);
$router->get('/updates/{id}', [UpdateController::class, 'show'], ['auth', 'permission:releases.view']);
$router->post('/updates/{id}/delete', [UpdateController::class, 'destroy'], ['auth', 'permission:releases.manage']);
$router->post('/updates/{id}/update', [UpdateController::class, 'update'], ['auth', 'permission:releases.manage']);
$router->post('/updates/{id}/publish', [UpdateController::class, 'publish'], ['auth', 'permission:releases.manage']);
$router->post('/updates/{id}/sign', [UpdateController::class, 'sign'], ['auth', 'permission:releases.manage']);
$router->post('/updates/{id}/deploy', [UpdateController::class, 'deploy'], ['auth', 'permission:releases.manage']);
$router->get('/updates/files/{id}', [UpdateController::class, 'downloadFile'], ['auth', 'permission:releases.view']);
$router->post('/updates/deployments/{id}/status', [UpdateController::class, 'updateDeployment'], ['auth', 'permission:releases.manage']);

// Monitoring
$router->get('/monitoring', [MonitoringController::class, 'index'], ['auth', 'permission:monitoring.view']);
$router->get('/monitoring/{id}', [MonitoringController::class, 'show'], ['auth', 'permission:monitoring.view']);
$router->post('/monitoring/{id}/rotate-secret', [MonitoringController::class, 'rotateSecret'], ['auth', 'permission:monitoring.manage']);
$router->post('/monitoring/{id}/update-policy', [MonitoringController::class, 'updatePolicy'], ['auth', 'permission:monitoring.manage']);
$router->post('/monitoring/{id}/security-findings/{findingId}/status', [MonitoringController::class, 'updateSecurityFinding'], ['auth', 'permission:monitoring.manage']);
$router->post('/monitoring/{id}/security-findings/{findingId}/delete', [MonitoringController::class, 'deleteSecurityFinding'], ['auth', 'permission:monitoring.manage']);

// Promotions and referrals
$router->get('/promos', [PromoController::class, 'index'], ['auth', 'permission:promos.view']);
$router->post('/promos', [PromoController::class, 'store'], ['auth', 'permission:promos.manage']);
$router->post('/promos/{id}/update', [PromoController::class, 'update'], ['auth', 'permission:promos.manage']);
$router->post('/promos/{id}/delete', [PromoController::class, 'destroy'], ['auth', 'permission:promos.manage']);
$router->get('/referrals', [PromoController::class, 'referrals'], ['auth', 'permission:promos.view']);
$router->post('/referrals', [PromoController::class, 'storeReferral'], ['auth', 'permission:promos.manage']);
$router->post('/referrals/{id}/convert', [PromoController::class, 'convertReferral'], ['auth', 'permission:promos.manage']);

// Reports
$router->get('/reports', [ReportController::class, 'index'], ['auth', 'permission:reports.view']);
$router->get('/reports/export', [ReportController::class, 'export'], ['auth', 'permission:reports.export']);
$router->get('/reports/print', [ReportController::class, 'printView'], ['auth', 'permission:reports.view']);

// Settings, admins, audit, backup
$router->get('/settings', [SettingController::class, 'index'], ['auth', 'permission:settings.view']);
$router->get('/branding-logo', [App\Core\BrandingLogo::class, 'serve']);
$router->post('/settings', [SettingController::class, 'update'], ['auth', 'permission:settings.manage']);
$router->get('/system/update/status', [SystemUpdateController::class, 'status'], ['auth', 'permission:settings.manage']);
$router->post('/system/update', [SystemUpdateController::class, 'apply'], ['auth', 'permission:settings.manage']);
$router->get('/settings/sync', [SettingController::class, 'sync'], ['auth', 'permission:settings.view']);
$router->post('/settings/sync', [SettingController::class, 'updateSync'], ['auth', 'permission:settings.manage']);
$router->post('/settings/sync/request', [SettingController::class, 'requestSync'], ['auth', 'permission:catalog.sync']);
$router->post('/settings/sync/request/{id}', [SettingController::class, 'requestSync'], ['auth', 'permission:catalog.sync']);
$router->get('/settings/audit', [SettingController::class, 'auditLog'], ['auth', 'permission:audit.view']);
$router->get('/settings/backup', [SettingController::class, 'backup'], ['auth', 'permission:backup.manage']);
$router->post('/settings/backup', [SettingController::class, 'createBackup'], ['auth', 'permission:backup.manage']);
$router->get('/settings/backup/{file}', [SettingController::class, 'downloadBackup'], ['auth', 'permission:backup.manage']);
$router->get('/admins', [AdminController::class, 'index'], ['auth', 'permission:admins.view']);
$router->post('/admins', [AdminController::class, 'store'], ['auth', 'permission:admins.manage']);
$router->post('/admins/{id}/update', [AdminController::class, 'update'], ['auth', 'permission:admins.manage']);
$router->post('/admins/{id}/roles', [AdminController::class, 'updateRoles'], ['auth', 'permission:admins.manage']);
$router->post('/admins/{id}/status', [AdminController::class, 'toggleStatus'], ['auth', 'permission:admins.manage']);
$router->post('/profile', [AdminController::class, 'updateProfile'], ['auth']);
$router->get('/admin-avatar/{id}', [App\Core\AdminAvatar::class, 'serve'], ['auth']);

// Notifications + global search
$router->get('/notifications', [NotificationController::class, 'index'], ['auth']);
$router->post('/notifications/read-all', [NotificationController::class, 'readAll'], ['auth']);
$router->get('/notifications/{id}/open', [NotificationController::class, 'open'], ['auth']);
$router->get('/search', [DashboardController::class, 'search'], ['auth']);
