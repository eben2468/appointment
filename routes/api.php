<?php
/**
 * ---------------------------------------------------------------------------
 * Internal JSON endpoints used by the client runtime.
 *
 * These are not a public API: they are session-authenticated and CSRF-protected
 * exactly like the HTML routes. The two availability endpoints are reachable
 * without signing in because the public request form needs them — they return
 * only "available" or "unavailable" and never disclose who is in the diary.
 * ---------------------------------------------------------------------------
 */
declare(strict_types=1);

use App\Controllers\Api\ActionController;
use App\Controllers\Api\LookupController;

/** @var App\Core\Router $router */
$router = $this->router();

// ------------------------------------------------------- public availability

$router->get('/api/availability/month', [LookupController::class, 'availabilityMonth'], ['throttle:240,60']);
$router->get('/api/availability/slots', [LookupController::class, 'availabilitySlots'], ['throttle:240,60']);

// --------------------------------------------------------------- signed in

$router->group(['middleware' => ['auth']], static function ($router): void {
    $router->get('/api/search', [LookupController::class, 'search'], ['can:appointments.view']);
    $router->get('/api/calendar', [LookupController::class, 'calendar'], ['can:calendar.view']);
    $router->get('/api/availability/rooms', [LookupController::class, 'freeRooms'], ['can:appointments.create']);
    $router->get('/api/visitors/lookup', [LookupController::class, 'visitorLookup'], ['can:visitors.view']);
    $router->get('/api/availability/suggest', [LookupController::class, 'suggestSlots'], ['can:appointments.view']);

    // Appointment workflow
    $router->post('/api/appointments/{id:int}/approve', [ActionController::class, 'approve'], ['can:appointments.approve']);
    $router->post('/api/appointments/{id:int}/decline', [ActionController::class, 'decline'], ['can:appointments.decline']);
    $router->post('/api/appointments/{id:int}/cancel', [ActionController::class, 'cancel'], ['can:appointments.cancel']);
    $router->post('/api/appointments/{id:int}/reschedule', [ActionController::class, 'reschedule'], ['can:appointments.reschedule']);
    $router->post('/api/appointments/{id:int}/request-info', [ActionController::class, 'requestInformation'], ['can:appointments.approve']);
    $router->post('/api/appointments/{id:int}/suggest-alternative', [ActionController::class, 'suggestAlternative'], ['can:appointments.reschedule']);
    $router->post('/api/appointments/{id:int}/complete', [ActionController::class, 'complete'], ['can:appointments.complete']);
    $router->post('/api/appointments/{id:int}/no-show', [ActionController::class, 'noShow'], ['can:appointments.complete']);
    $router->post('/api/appointments/{id:int}/check-in', [ActionController::class, 'checkIn'], ['can:appointments.checkin']);
    $router->post('/api/appointments/{id:int}/check-out', [ActionController::class, 'checkOut'], ['can:appointments.checkin']);
    $router->post('/api/appointments/{id:int}/note', [ActionController::class, 'addNote'], ['can:appointments.notes']);
    $router->post('/api/appointments/{id:int}/message', [ActionController::class, 'sendMessage'], ['can:notifications.send']);
    $router->post('/api/appointments/{id:int}/reminder', [ActionController::class, 'sendReminder'], ['can:notifications.send']);
    $router->post('/api/appointments/{id:int}/delete', [ActionController::class, 'deleteAppointment'], ['can:appointments.delete']);
    $router->post('/api/appointments/{id:int}/followup', [ActionController::class, 'addFollowUp'], ['can:followups.manage']);

    // Follow-ups
    $router->post('/api/followups/{id:int}/status', [ActionController::class, 'followUpStatus'], ['can:followups.manage']);
    $router->post('/api/followups/{id:int}/delete', [ActionController::class, 'deleteFollowUp'], ['can:followups.manage']);

    // Notifications
    $router->post('/api/notifications/{id:int}/read', [ActionController::class, 'readNotification']);
    $router->post('/api/notifications/read-all', [ActionController::class, 'readAllNotifications']);
});
