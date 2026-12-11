<?php
/**
 * ---------------------------------------------------------------------------
 * Web routes
 *
 * Middleware:
 *   auth              — a signed-in user is required
 *   guest             — only for visitors who are not signed in
 *   role:a,b          — the user's role must be one of these
 *   can:x,y           — the user must hold one of these permissions
 *   throttle:max,secs — rate limit per IP per path
 *   no-csrf           — skip CSRF (used only where there is no session to protect)
 * ---------------------------------------------------------------------------
 */
declare(strict_types=1);

use App\Controllers\AppointmentController;
use App\Controllers\AttachmentController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\AvailabilityController;
use App\Controllers\BackupController;
use App\Controllers\CalendarController;
use App\Controllers\CatalogueController;
use App\Controllers\CheckInController;
use App\Controllers\DashboardController;
use App\Controllers\ExecutiveController;
use App\Controllers\FollowUpController;
use App\Controllers\InstallController;
use App\Controllers\MyAppointmentController;
use App\Controllers\NotificationController;
use App\Controllers\PortalController;
use App\Controllers\VisitorMessageController;
use App\Controllers\ProfileController;
use App\Controllers\RecurringController;
use App\Controllers\ReportController;
use App\Controllers\RoleController;
use App\Controllers\RoomController;
use App\Controllers\SettingsController;
use App\Controllers\TemplateController;
use App\Controllers\UserController;
use App\Controllers\VisitorController;
use App\Controllers\WaitingListController;
use App\Core\Auth;
use App\Core\Response;

/** @var App\Core\Router $router */
$router = $this->router();

// ---------------------------------------------------------------- installer

$router->get('/install', [InstallController::class, 'index']);
$router->post('/install/run', [InstallController::class, 'run'], ['throttle:12,600']);

// ------------------------------------------------------------------- public

$router->get('/', static function (): void {
    Response::redirect(Auth::check() ? Auth::homePath() : '/appointment');
});

$router->get('/appointment', [PortalController::class, 'index']);
$router->get('/appointment/request', [PortalController::class, 'requestForm']);
$router->post('/appointment/request', [PortalController::class, 'submit'], ['throttle:8,900']);
$router->get('/appointment/submitted/{token}', [PortalController::class, 'confirmation']);
$router->get('/appointment/status', [PortalController::class, 'statusForm']);
$router->post('/appointment/status', [PortalController::class, 'statusLookup'], ['throttle:15,600']);
$router->get('/appointment/track/{token}', [PortalController::class, 'track']);
$router->post('/appointment/track/{token}/cancel', [PortalController::class, 'cancel'], ['throttle:10,600']);
$router->post('/appointment/track/{token}/reschedule', [PortalController::class, 'requestReschedule'], ['throttle:10,600']);
$router->post('/appointment/track/{token}/message', [PortalController::class, 'message'], ['throttle:12,600']);
$router->post('/appointment/waiting-list', [PortalController::class, 'joinWaitingList'], ['throttle:8,900']);
$router->get('/appointment/qr/{token}', [PortalController::class, 'qr']);
$router->get('/appointment/print/{token}', [PortalController::class, 'printable']);

// ----------------------------------------------------------- authentication

$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest', 'throttle:12,600']);
$router->get('/login/verify', [AuthController::class, 'showVerify']);
$router->post('/login/verify', [AuthController::class, 'verify'], ['throttle:10,600']);
$router->post('/login/verify/resend', [AuthController::class, 'resendCode'], ['throttle:4,600']);
$router->post('/logout', [AuthController::class, 'logout']);

$router->get('/forgot-password', [AuthController::class, 'showForgot'], ['guest']);
$router->post('/forgot-password', [AuthController::class, 'sendReset'], ['guest', 'throttle:6,900']);
$router->get('/reset-password/{selector}/{token}', [AuthController::class, 'showReset'], ['guest']);
$router->post('/reset-password', [AuthController::class, 'reset'], ['guest', 'throttle:8,900']);

// ------------------------------------------------------------------ profile

$router->group(['middleware' => ['auth']], static function ($router): void {
    $router->get('/profile', [ProfileController::class, 'index']);
    $router->post('/profile', [ProfileController::class, 'update']);
    $router->get('/profile/security', [ProfileController::class, 'security']);
    $router->post('/profile/security/password', [ProfileController::class, 'changePassword']);
    $router->post('/profile/security/2fa', [ProfileController::class, 'toggleTwoFactor']);
    $router->get('/password/change', [ProfileController::class, 'forcedChange']);
    $router->post('/password/change', [ProfileController::class, 'changePassword']);
});

// --------------------------------------------------------------- dashboards

$router->get('/dashboard', [DashboardController::class, 'index'], ['auth', 'can:dashboard.view']);
$router->get('/admin', [DashboardController::class, 'admin'], ['auth', 'role:super-admin']);

$router->group(['middleware' => ['auth', 'role:vice-chancellor,super-admin']], static function ($router): void {
    $router->get('/executive', [ExecutiveController::class, 'index']);
    $router->get('/executive/today', [ExecutiveController::class, 'today']);
    $router->get('/executive/brief/{id:int}', [ExecutiveController::class, 'brief']);
});

// ------------------------------------------------------------- appointments

$router->group(['middleware' => ['auth']], static function ($router): void {
    $router->get('/requests', [AppointmentController::class, 'queue'], ['can:appointments.view']);
    $router->get('/messages', [VisitorMessageController::class, 'index'], ['can:appointments.view']);

    $router->get('/appointments', [AppointmentController::class, 'index'], ['can:appointments.view']);
    $router->get('/appointments/export', [AppointmentController::class, 'export'], ['can:reports.export']);
    $router->get('/appointments/new', [AppointmentController::class, 'create'], ['can:appointments.create']);
    $router->get('/appointments/create', [AppointmentController::class, 'createModal'], ['can:appointments.create']);
    $router->post('/appointments', [AppointmentController::class, 'store'], ['can:appointments.create']);

    $router->get('/appointments/{id:int}', [AppointmentController::class, 'show'], ['can:appointments.view,appointments.view_own']);
    $router->get('/appointments/{id:int}/edit', [AppointmentController::class, 'edit'], ['can:appointments.edit']);
    $router->post('/appointments/{id:int}', [AppointmentController::class, 'update'], ['can:appointments.edit']);
    $router->get('/appointments/{id:int}/print', [AppointmentController::class, 'printSheet'], ['can:appointments.view']);
    $router->post('/appointments/{id:int}/messages', [VisitorMessageController::class, 'reply'], ['can:appointments.view', 'throttle:30,600']);
    $router->get('/appointments/{id:int}/pdf', [AppointmentController::class, 'pdf'], ['can:appointments.view']);

    // Modal panels loaded over AJAX
    $router->get('/appointments/{id:int}/panel/approve', [AppointmentController::class, 'approvePanel'], ['can:appointments.approve']);
    $router->get('/appointments/{id:int}/panel/reschedule', [AppointmentController::class, 'reschedulePanel'], ['can:appointments.reschedule']);
    $router->get('/appointments/{id:int}/panel/message', [AppointmentController::class, 'messagePanel'], ['can:notifications.send']);
    $router->get('/appointments/{id:int}/panel/note', [AppointmentController::class, 'notePanel'], ['can:appointments.notes']);
    $router->get('/appointments/{id:int}/panel/complete', [AppointmentController::class, 'completePanel'], ['can:appointments.complete']);
    $router->get('/appointments/{id:int}/panel/followup', [AppointmentController::class, 'followUpPanel'], ['can:followups.manage']);
    $router->get('/appointments/{id:int}/panel/alternative', [AppointmentController::class, 'alternativePanel'], ['can:appointments.reschedule']);
});

// ----------------------------------------------------------------- calendar

$router->get('/calendar', [CalendarController::class, 'index'], ['auth', 'can:calendar.view']);

// ----------------------------------------------------------------- visitors

$router->group(['middleware' => ['auth']], static function ($router): void {
    $router->get('/visitors', [VisitorController::class, 'index'], ['can:visitors.view']);
    $router->get('/visitors/export', [VisitorController::class, 'export'], ['can:reports.export']);
    $router->get('/visitors/new', [VisitorController::class, 'create'], ['can:visitors.manage']);
    $router->post('/visitors', [VisitorController::class, 'store'], ['can:visitors.manage']);
    $router->get('/visitors/{id:int}', [VisitorController::class, 'show'], ['can:visitors.view']);
    $router->get('/visitors/{id:int}/edit', [VisitorController::class, 'edit'], ['can:visitors.manage']);
    $router->post('/visitors/{id:int}', [VisitorController::class, 'update'], ['can:visitors.manage']);
    $router->post('/visitors/{id:int}/delete', [VisitorController::class, 'destroy'], ['can:visitors.delete']);
});

// ------------------------------------------------------------ meeting rooms

$router->group(['middleware' => ['auth']], static function ($router): void {
    $router->get('/rooms', [RoomController::class, 'index'], ['can:rooms.view']);
    $router->get('/rooms/new', [RoomController::class, 'create'], ['can:rooms.manage']);
    $router->post('/rooms', [RoomController::class, 'store'], ['can:rooms.manage']);
    $router->get('/rooms/{id:int}/edit', [RoomController::class, 'edit'], ['can:rooms.manage']);
    $router->post('/rooms/{id:int}', [RoomController::class, 'update'], ['can:rooms.manage']);
    $router->post('/rooms/{id:int}/delete', [RoomController::class, 'destroy'], ['can:rooms.manage']);
});

// ------------------------------------------------------------- availability

$router->group(['middleware' => ['auth']], static function ($router): void {
    $router->get('/availability', [AvailabilityController::class, 'index'], ['can:availability.view']);
    $router->post('/availability/hours', [AvailabilityController::class, 'saveHours'], ['can:availability.manage']);
    $router->post('/availability/block', [AvailabilityController::class, 'storeBlock'], ['can:availability.manage']);
    $router->post('/availability/block/{id:int}/delete', [AvailabilityController::class, 'deleteBlock'], ['can:availability.manage']);
    $router->post('/availability/holiday', [AvailabilityController::class, 'storeHoliday'], ['can:availability.manage']);
    $router->post('/availability/holiday/{id:int}/delete', [AvailabilityController::class, 'deleteHoliday'], ['can:availability.manage']);
});

// ------------------------------------------------------- recurring meetings

$router->group(['middleware' => ['auth', 'can:recurring.manage']], static function ($router): void {
    $router->get('/recurring', [RecurringController::class, 'index']);
    $router->get('/recurring/new', [RecurringController::class, 'create']);
    $router->post('/recurring', [RecurringController::class, 'store']);
    $router->get('/recurring/{id:int}', [RecurringController::class, 'show']);
    $router->get('/recurring/{id:int}/edit', [RecurringController::class, 'edit']);
    $router->post('/recurring/{id:int}', [RecurringController::class, 'update']);
    $router->post('/recurring/{id:int}/end', [RecurringController::class, 'end']);
    $router->post('/recurring/{id:int}/generate', [RecurringController::class, 'generate']);
});

// ------------------------------------------------------------- waiting list

$router->group(['middleware' => ['auth', 'can:waitlist.manage']], static function ($router): void {
    $router->get('/waiting-list', [WaitingListController::class, 'index']);
    $router->get('/waiting-list/{id:int}/panel', [WaitingListController::class, 'convertPanel']);
    $router->post('/waiting-list/{id:int}/convert', [WaitingListController::class, 'convert']);
    $router->post('/waiting-list/{id:int}/status', [WaitingListController::class, 'status']);
});

// ---------------------------------------------------------------- follow-ups

$router->group(['middleware' => ['auth']], static function ($router): void {
    $router->get('/follow-ups', [FollowUpController::class, 'index'], ['can:followups.view']);
    $router->get('/follow-ups/new', [FollowUpController::class, 'create'], ['can:followups.manage']);
    $router->post('/follow-ups', [FollowUpController::class, 'store'], ['can:followups.manage']);
    $router->get('/follow-ups/{id:int}', [FollowUpController::class, 'show'], ['can:followups.view']);
    $router->get('/follow-ups/{id:int}/edit', [FollowUpController::class, 'edit'], ['can:followups.manage']);
    $router->post('/follow-ups/{id:int}', [FollowUpController::class, 'update'], ['can:followups.manage']);
});

// ----------------------------------------------------------------- check-in

$router->group(['middleware' => ['auth', 'can:appointments.checkin']], static function ($router): void {
    $router->get('/checkin', [CheckInController::class, 'index']);
    $router->post('/checkin/lookup', [CheckInController::class, 'lookup']);
    $router->get('/checkin/scan/{token}', [CheckInController::class, 'scan']);
});

// ------------------------------------------------------------ notifications

$router->group(['middleware' => ['auth', 'can:notifications.view']], static function ($router): void {
    $router->get('/notifications', [NotificationController::class, 'index']);
    $router->get('/notifications/recent', [NotificationController::class, 'recent']);
    $router->get('/notifications/log', [NotificationController::class, 'log']);
    $router->get('/notifications/reminders', [NotificationController::class, 'reminders']);
});

// ------------------------------------------------------------------ reports

$router->group(['middleware' => ['auth', 'can:reports.view']], static function ($router): void {
    $router->get('/reports', [ReportController::class, 'index']);
    $router->get('/reports/{report:[a-z-]+}', [ReportController::class, 'show']);
    $router->get('/reports/{report:[a-z-]+}/export/{format:[a-z]+}', [ReportController::class, 'export'], ['can:reports.export']);
});

// ------------------------------------------------------------ staff portal

$router->group(['middleware' => ['auth', 'can:appointments.view_own,appointments.view']], static function ($router): void {
    $router->get('/my/appointments', [MyAppointmentController::class, 'index']);
    $router->get('/my/appointments/new', [MyAppointmentController::class, 'create']);
    $router->post('/my/appointments', [MyAppointmentController::class, 'store']);
    $router->get('/my/appointments/{id:int}', [MyAppointmentController::class, 'show']);
    $router->post('/my/appointments/{id:int}/cancel', [MyAppointmentController::class, 'cancel']);
});

// -------------------------------------------------------------- attachments

$router->get('/attachments/{id:int}', [AttachmentController::class, 'show'], ['auth']);
$router->post('/attachments/{id:int}/delete', [AttachmentController::class, 'destroy'], ['auth', 'can:appointments.edit']);

// --------------------------------------------------------------- storage

$router->get('/storage/public/{path:.+}', [AttachmentController::class, 'publicFile']);

// ----------------------------------------------------------- administration

$router->group(['prefix' => '/admin', 'middleware' => ['auth']], static function ($router): void {
    // Users
    $router->get('/users', [UserController::class, 'index'], ['can:users.view']);
    $router->get('/users/new', [UserController::class, 'create'], ['can:users.manage']);
    $router->post('/users', [UserController::class, 'store'], ['can:users.manage']);
    $router->get('/users/{id:int}', [UserController::class, 'show'], ['can:users.view']);
    $router->get('/users/{id:int}/edit', [UserController::class, 'edit'], ['can:users.manage']);
    $router->post('/users/{id:int}', [UserController::class, 'update'], ['can:users.manage']);
    $router->post('/users/{id:int}/reset-password', [UserController::class, 'resetPassword'], ['can:users.manage']);
    $router->post('/users/{id:int}/delete', [UserController::class, 'destroy'], ['can:users.manage']);
    $router->get('/sign-in-activity', [UserController::class, 'activity'], ['can:users.view']);

    // Roles and permissions
    $router->get('/roles', [RoleController::class, 'index'], ['can:roles.manage']);
    $router->get('/roles/{id:int}', [RoleController::class, 'edit'], ['can:roles.manage']);
    $router->post('/roles/{id:int}', [RoleController::class, 'update'], ['can:roles.manage']);

    // Categories and departments
    $router->get('/categories', [CatalogueController::class, 'categories'], ['can:categories.manage']);
    $router->post('/categories', [CatalogueController::class, 'storeCategory'], ['can:categories.manage']);
    $router->post('/categories/{id:int}', [CatalogueController::class, 'updateCategory'], ['can:categories.manage']);
    $router->post('/categories/{id:int}/delete', [CatalogueController::class, 'deleteCategory'], ['can:categories.manage']);
    $router->post('/categories/reorder', [CatalogueController::class, 'reorderCategories'], ['can:categories.manage']);

    $router->get('/departments', [CatalogueController::class, 'departments'], ['can:departments.manage']);
    $router->post('/departments', [CatalogueController::class, 'storeDepartment'], ['can:departments.manage']);
    $router->post('/departments/{id:int}', [CatalogueController::class, 'updateDepartment'], ['can:departments.manage']);
    $router->post('/departments/{id:int}/delete', [CatalogueController::class, 'deleteDepartment'], ['can:departments.manage']);

    // Message templates
    $router->get('/templates', [TemplateController::class, 'index'], ['can:templates.manage']);
    $router->get('/templates/{id:int}', [TemplateController::class, 'edit'], ['can:templates.manage']);
    $router->post('/templates/{id:int}', [TemplateController::class, 'update'], ['can:templates.manage']);
    $router->get('/templates/{id:int}/preview', [TemplateController::class, 'preview'], ['can:templates.manage']);

    // Settings
    $router->get('/settings', [SettingsController::class, 'index'], ['can:settings.manage']);
    $router->get('/settings/{group:[a-z_]+}', [SettingsController::class, 'index'], ['can:settings.manage']);
    $router->post('/settings/save', [SettingsController::class, 'save'], ['can:settings.manage']);
    $router->post('/settings/logo', [SettingsController::class, 'uploadLogo'], ['can:settings.manage']);
    $router->post('/settings/login-image', [SettingsController::class, 'uploadLoginImage'], ['can:settings.manage']);
    $router->post('/settings/login-image/overlay', [SettingsController::class, 'saveLoginImageOverlay'], ['can:settings.manage']);
    $router->post('/settings/login-image/remove', [SettingsController::class, 'removeLoginImage'], ['can:settings.manage']);

    // Photographs the public homepage carries. The slot names where it goes.
    $router->post('/settings/portal-image/{slot:[a-z]+}', [SettingsController::class, 'uploadPortalImage'], ['can:settings.manage']);
    $router->post('/settings/portal-image/{slot:[a-z]+}/remove', [SettingsController::class, 'removePortalImage'], ['can:settings.manage']);
    $router->post('/settings/portal-overlay', [SettingsController::class, 'savePortalOverlay'], ['can:settings.manage']);
    $router->post('/settings/mail-test', [SettingsController::class, 'testMail'], ['can:settings.manage']);
    $router->post('/settings/demo-purge', [SettingsController::class, 'purgeDemo'], ['role:super-admin']);

    // Activity log
    $router->get('/audit', [AuditController::class, 'index'], ['can:audit.view']);
    $router->get('/audit/export', [AuditController::class, 'export'], ['can:audit.view']);

    // Backups
    $router->get('/backups', [BackupController::class, 'index'], ['can:backup.manage']);
    $router->post('/backups', [BackupController::class, 'create'], ['can:backup.manage']);
    $router->get('/backups/{name:[A-Za-z0-9._-]+}/download', [BackupController::class, 'download'], ['can:backup.manage']);
    $router->post('/backups/{name:[A-Za-z0-9._-]+}/delete', [BackupController::class, 'destroy'], ['can:backup.manage']);

    // Diagnostics
    $router->get('/diagnostics', [SettingsController::class, 'diagnostics'], ['role:super-admin']);
});
