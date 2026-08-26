<?php
declare(strict_types=1);

namespace Database;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Str;

/**
 * Reference-data seeder. Idempotent: it inserts what is missing and leaves
 * existing rows alone, so it is safe to re-run after an upgrade.
 */
final class Seeder
{
    public static function run(): array
    {
        $report = [];

        $report['roles']       = self::roles();
        $report['permissions'] = self::permissions();
        $report['grants']      = self::rolePermissions();
        $report['statuses']    = self::statuses();
        $report['categories']  = self::categories();
        $report['rooms']       = self::rooms();
        $report['departments'] = self::departments();
        $report['availability']= self::availability();
        $report['holidays']    = self::holidays();
        $report['settings']    = self::settings();
        $report['templates']   = self::templates();

        return $report;
    }

    private static function now(): string
    {
        return Dates::utcStamp();
    }

    /** Insert a row only when the unique key is absent. */
    private static function ensure(string $table, string $keyColumn, string $keyValue, array $data): bool
    {
        $exists = Database::value(
            sprintf('SELECT id FROM `%s` WHERE `%s` = ?', $table, $keyColumn),
            [$keyValue]
        );

        if ($exists !== null) {
            return false;
        }

        Database::insert($table, $data);

        return true;
    }

    // ------------------------------------------------------------------ roles

    private const ROLES = [
        ['super-admin', 'Super Administrator', 'Full system access: users, roles, configuration and audit.', 10],
        ['secretary', 'Secretary to the Vice-Chancellor', 'Runs the appointment desk day to day.', 20],
        ['vice-chancellor', 'Vice-Chancellor', 'Executive view of the schedule, with approval authority.', 15],
        ['staff', 'Staff / Internal User', 'University staff who request appointments with the Vice-Chancellor.', 60],
    ];

    private static function roles(): int
    {
        $count = 0;

        foreach (self::ROLES as [$slug, $name, $description, $level]) {
            $count += self::ensure('roles', 'slug', $slug, [
                'slug'        => $slug,
                'name'        => $name,
                'description' => $description,
                'level'       => $level,
                'is_system'   => 1,
                'created_at'  => self::now(),
            ]) ? 1 : 0;
        }

        return $count;
    }

    // ------------------------------------------------------------ permissions

    /** slug => [display name, module] */
    public const PERMISSIONS = [
        'dashboard.view'            => ['View dashboard', 'Dashboard'],
        'appointments.view'         => ['View all appointments', 'Appointments'],
        'appointments.view_own'     => ['View own appointment requests', 'Appointments'],
        'appointments.view_private' => ['See details of confidential appointments', 'Appointments'],
        'appointments.create'       => ['Create appointments', 'Appointments'],
        'appointments.edit'         => ['Edit appointment details', 'Appointments'],
        'appointments.approve'      => ['Approve appointment requests', 'Appointments'],
        'appointments.decline'      => ['Decline appointment requests', 'Appointments'],
        'appointments.reschedule'   => ['Reschedule appointments', 'Appointments'],
        'appointments.cancel'       => ['Cancel appointments', 'Appointments'],
        'appointments.complete'     => ['Mark appointments completed or no-show', 'Appointments'],
        'appointments.checkin'      => ['Check visitors in and out', 'Appointments'],
        'appointments.notes'        => ['Add meeting notes', 'Appointments'],
        'appointments.delete'       => ['Delete appointments', 'Appointments'],
        'calendar.view'             => ['View the calendar', 'Calendar'],
        'calendar.manage'           => ['Move appointments and create events on the calendar', 'Calendar'],
        'visitors.view'             => ['View visitor records', 'Visitors'],
        'visitors.manage'           => ['Add and edit visitor records', 'Visitors'],
        'visitors.delete'           => ['Delete visitor records', 'Visitors'],
        'rooms.view'                => ['View meeting rooms', 'Meeting rooms'],
        'rooms.manage'              => ['Add and edit meeting rooms', 'Meeting rooms'],
        'availability.view'         => ['View availability and blocked time', 'Availability'],
        'availability.manage'       => ['Set working hours and block time', 'Availability'],
        'recurring.manage'          => ['Manage recurring meetings', 'Availability'],
        'waitlist.manage'           => ['Manage the waiting list', 'Availability'],
        'followups.view'            => ['View follow-up tasks', 'Follow-ups'],
        'followups.manage'          => ['Create and complete follow-up tasks', 'Follow-ups'],
        'notifications.view'        => ['View notifications', 'Notifications'],
        'notifications.send'        => ['Send messages to visitors', 'Notifications'],
        'templates.manage'          => ['Edit notification templates', 'Notifications'],
        'reports.view'              => ['View reports', 'Reports'],
        'reports.export'            => ['Export reports to PDF, Excel and CSV', 'Reports'],
        'audit.view'                => ['View the activity log', 'Audit'],
        'users.view'                => ['View user accounts', 'Administration'],
        'users.manage'              => ['Create, edit and suspend user accounts', 'Administration'],
        'roles.manage'              => ['Manage roles and permissions', 'Administration'],
        'categories.manage'         => ['Manage appointment categories', 'Administration'],
        'departments.manage'        => ['Manage departments', 'Administration'],
        'settings.manage'           => ['Change system settings', 'Administration'],
        'backup.manage'             => ['Run and download backups', 'Administration'],
    ];

    private static function permissions(): int
    {
        $count = 0;

        foreach (self::PERMISSIONS as $slug => [$name, $module]) {
            $count += self::ensure('permissions', 'slug', $slug, [
                'slug'       => $slug,
                'name'       => $name,
                'module'     => $module,
                'created_at' => self::now(),
            ]) ? 1 : 0;
        }

        return $count;
    }

    /** Baseline grants. Administrators can change these afterwards in the UI. */
    public const ROLE_GRANTS = [
        'super-admin' => ['*'],

        'secretary' => [
            'dashboard.view',
            'appointments.view', 'appointments.view_private', 'appointments.create', 'appointments.edit',
            'appointments.approve', 'appointments.decline', 'appointments.reschedule', 'appointments.cancel',
            'appointments.complete', 'appointments.checkin', 'appointments.notes',
            'calendar.view', 'calendar.manage',
            'visitors.view', 'visitors.manage',
            'rooms.view', 'rooms.manage',
            'availability.view', 'availability.manage', 'recurring.manage', 'waitlist.manage',
            'followups.view', 'followups.manage',
            'notifications.view', 'notifications.send', 'templates.manage',
            'reports.view', 'reports.export',
            'audit.view',
            'settings.manage',
        ],

        'vice-chancellor' => [
            'dashboard.view',
            'appointments.view', 'appointments.view_private', 'appointments.create',
            'appointments.approve', 'appointments.decline', 'appointments.complete', 'appointments.notes',
            'calendar.view', 'calendar.manage',
            'visitors.view',
            'availability.view', 'availability.manage',
            'followups.view', 'followups.manage',
            'notifications.view',
            'reports.view', 'reports.export',
        ],

        'staff' => [
            'appointments.view_own', 'appointments.create',
            'notifications.view',
        ],
    ];

    private static function rolePermissions(): int
    {
        $roleIds = [];
        foreach (Database::all('SELECT id, slug FROM roles') as $row) {
            $roleIds[$row['slug']] = (int) $row['id'];
        }

        $permissionIds = [];
        foreach (Database::all('SELECT id, slug FROM permissions') as $row) {
            $permissionIds[$row['slug']] = (int) $row['id'];
        }

        $count = 0;

        foreach (self::ROLE_GRANTS as $roleSlug => $grants) {
            if (!isset($roleIds[$roleSlug])) {
                continue;
            }

            $roleId = $roleIds[$roleSlug];
            $slugs  = $grants === ['*'] ? array_keys($permissionIds) : $grants;

            foreach ($slugs as $permissionSlug) {
                if (!isset($permissionIds[$permissionSlug])) {
                    continue;
                }

                $exists = Database::value(
                    'SELECT COUNT(*) FROM role_permissions WHERE role_id = ? AND permission_id = ?',
                    [$roleId, $permissionIds[$permissionSlug]]
                );

                if ((int) $exists === 0) {
                    Database::insert('role_permissions', [
                        'role_id'       => $roleId,
                        'permission_id' => $permissionIds[$permissionSlug],
                    ]);
                    $count++;
                }
            }
        }

        return $count;
    }

    // --------------------------------------------------------------- statuses

    /** slug, name, colour, terminal, blocks slot, order, description */
    public const STATUSES = [
        ['pending', 'Pending review', '#B45309', 0, 0, 10, 'Request received and waiting for the office to review it.'],
        ['info_requested', 'More information requested', '#7C3AED', 0, 0, 20, 'The office has asked the requester for further details.'],
        ['confirmed', 'Confirmed', '#15803D', 0, 1, 30, 'Approved and on the schedule.'],
        ['rescheduled', 'Rescheduled', '#0E7490', 0, 1, 40, 'Moved to a new date or time; still on the schedule.'],
        ['checked_in', 'Checked in', '#1D4ED8', 0, 1, 50, 'The visitor has arrived and is waiting or in the meeting.'],
        ['completed', 'Completed', '#334155', 1, 0, 60, 'The meeting took place.'],
        ['declined', 'Declined', '#B91C1C', 1, 0, 70, 'The office was unable to grant the request.'],
        ['cancelled', 'Cancelled', '#78716C', 1, 0, 80, 'Called off by the office or by the visitor.'],
        ['no_show', 'No-show', '#9A3412', 1, 0, 90, 'The visitor did not attend.'],
    ];

    private static function statuses(): int
    {
        $count = 0;

        foreach (self::STATUSES as [$slug, $name, $colour, $terminal, $blocks, $order, $description]) {
            $exists = Database::value('SELECT COUNT(*) FROM appointment_statuses WHERE slug = ?', [$slug]);

            if ((int) $exists === 0) {
                Database::insert('appointment_statuses', [
                    'slug'        => $slug,
                    'name'        => $name,
                    'description' => $description,
                    'colour'      => $colour,
                    'is_terminal' => $terminal,
                    'blocks_slot' => $blocks,
                    'sort_order'  => $order,
                    'is_active'   => 1,
                ]);
                $count++;
            }
        }

        return $count;
    }

    // ------------------------------------------------------------- categories

    private const CATEGORIES = [
        ['Academic Matters', 30, '#1B3A6B', 0],
        ['Administrative Matters', 30, '#334155', 0],
        ['Student Matters', 20, '#0E7490', 0],
        ['Staff Matters', 30, '#0F766E', 0],
        ['Partnership / Collaboration', 45, '#7C3AED', 0],
        ['Government / Official Visit', 60, '#9A3412', 0],
        ['Corporate Meeting', 45, '#B45309', 0],
        ['International Relations', 60, '#1D4ED8', 0],
        ['Research', 45, '#15803D', 0],
        ['Community Engagement', 30, '#166534', 0],
        ['Media Engagement', 30, '#BE123C', 0],
        ['Personal / Private', 30, '#57534E', 1],
        ['Other', 30, '#64748B', 0],
    ];

    private static function categories(): int
    {
        $count = 0;
        $order = 10;

        foreach (self::CATEGORIES as [$name, $duration, $colour, $confidential]) {
            $count += self::ensure('appointment_categories', 'slug', Str::slug($name), [
                'name'              => $name,
                'slug'              => Str::slug($name),
                'colour'            => $colour,
                'default_duration'  => $duration,
                'requires_approval' => 1,
                'is_confidential'   => $confidential,
                'sort_order'        => $order,
                'is_active'         => 1,
                'created_at'        => self::now(),
            ]) ? 1 : 0;

            $order += 10;
        }

        return $count;
    }

    // ------------------------------------------------------------------ rooms

    private const ROOMS = [
        ['VC Office', 'VCO', 'Administration Block, 2nd Floor', 4, 'Conference table, whiteboard, air conditioning', 'physical'],
        ['VC Boardroom', 'VCB', 'Administration Block, 2nd Floor', 16, 'Projector, video conferencing, air conditioning, refreshment service', 'physical'],
        ['Senate Conference Room', 'SCR', 'Administration Block, 3rd Floor', 40, 'Public address system, projector, recording facility', 'physical'],
        ['Council Chamber', 'CCH', 'Administration Block, 3rd Floor', 60, 'Public address system, projector, press gallery', 'physical'],
        ['Conference Room A', 'CRA', 'Central Administration', 20, 'Projector, whiteboard', 'physical'],
        ['Conference Room B', 'CRB', 'Central Administration', 12, 'Television screen, whiteboard', 'physical'],
        ['Virtual Meeting', 'VIRT', 'Online', 100, 'Video conferencing link issued with the confirmation', 'virtual'],
    ];

    private static function rooms(): int
    {
        $count = 0;
        $order = 10;

        foreach (self::ROOMS as [$name, $code, $location, $capacity, $facilities, $type]) {
            $count += self::ensure('meeting_rooms', 'name', $name, [
                'name'       => $name,
                'code'       => $code,
                'location'   => $location,
                'capacity'   => $capacity,
                'facilities' => $facilities,
                'room_type'  => $type,
                'status'     => 'available',
                'sort_order' => $order,
                'created_at' => self::now(),
            ]) ? 1 : 0;

            $order += 10;
        }

        return $count;
    }

    // ------------------------------------------------------------ departments

    private const DEPARTMENTS = [
        'Office of the Vice-Chancellor',
        'Office of the Registrar',
        'Finance Directorate',
        'Faculty of Science',
        'Faculty of Business',
        'Faculty of Arts & Social Sciences',
        'School of Theology & Missions',
        'School of Nursing & Midwifery',
        'Directorate of Research & Innovation',
        'Human Resource Directorate',
        'Information Technology Directorate',
        'Students Affairs Directorate',
        'Quality Assurance & Academic Planning',
        'Library Services',
        'Estate & Works Department',
    ];

    private static function departments(): int
    {
        $count = 0;

        foreach (self::DEPARTMENTS as $name) {
            $count += self::ensure('departments', 'name', $name, [
                'name'       => $name,
                'is_active'  => 1,
                'created_at' => self::now(),
            ]) ? 1 : 0;
        }

        return $count;
    }

    // ----------------------------------------------------------- availability

    private static function availability(): int
    {
        // Sunday and Saturday closed; Friday shortened, which matches a typical
        // Ghanaian university week at Valley View.
        $week = [
            0 => [false, '00:00:00', '00:00:00', null, null],
            1 => [true, '08:00:00', '17:00:00', '12:00:00', '13:00:00'],
            2 => [true, '08:00:00', '17:00:00', '12:00:00', '13:00:00'],
            3 => [true, '08:00:00', '17:00:00', '12:00:00', '13:00:00'],
            4 => [true, '08:00:00', '17:00:00', '12:00:00', '13:00:00'],
            5 => [true, '08:00:00', '14:00:00', null, null],
            6 => [false, '00:00:00', '00:00:00', null, null],
        ];

        $count = 0;

        foreach ($week as $day => [$working, $start, $end, $breakStart, $breakEnd]) {
            $exists = Database::value('SELECT COUNT(*) FROM availability_rules WHERE day_of_week = ?', [$day]);

            if ((int) $exists === 0) {
                Database::insert('availability_rules', [
                    'day_of_week'    => $day,
                    'is_working_day' => $working ? 1 : 0,
                    'start_time'     => $start,
                    'end_time'       => $end,
                    'break_start'    => $breakStart,
                    'break_end'      => $breakEnd,
                    'slot_minutes'   => 30,
                    'created_at'     => self::now(),
                ]);
                $count++;
            }
        }

        return $count;
    }

    // --------------------------------------------------------------- holidays

    /**
     * Ghanaian public holidays with fixed dates. Movable feasts (Good Friday,
     * Easter Monday, Eid al-Fitr, Eid al-Adha, Farmers' Day) change each year and
     * are added by the office from Availability → Holidays.
     */
    private const HOLIDAYS = [
        ['New Year\'s Day', '01-01'],
        ['Constitution Day', '01-07'],
        ['Independence Day', '03-06'],
        ['May Day', '05-01'],
        ['Founders\' Day', '08-04'],
        ['Kwame Nkrumah Memorial Day', '09-21'],
        ['Christmas Day', '12-25'],
        ['Boxing Day', '12-26'],
    ];

    private static function holidays(): int
    {
        $year  = (int) Dates::now()->format('Y');
        $count = 0;

        foreach (self::HOLIDAYS as [$name, $monthDay]) {
            $date   = $year . '-' . $monthDay;
            $exists = Database::value(
                'SELECT COUNT(*) FROM holidays WHERE name = ? AND holiday_date = ?',
                [$name, $date]
            );

            if ((int) $exists === 0) {
                Database::insert('holidays', [
                    'name'                => $name,
                    'holiday_date'        => $date,
                    'is_recurring_yearly' => 1,
                    'created_at'          => self::now(),
                ]);
                $count++;
            }
        }

        return $count;
    }

    // --------------------------------------------------------------- settings

    /** key => [value, group, type, label, description, options, order] */
    public static function settingDefinitions(): array
    {
        return [
            // General
            'university_name'    => ['Valley View University', 'general', 'string', 'University name', 'Appears in the header, emails and printed reports.', null, 10],
            'office_name'        => ['Office of the Vice-Chancellor', 'general', 'string', 'Office name', 'Shown beneath the university name.', null, 20],
            'system_name'        => ['Executive Appointment Management System', 'general', 'string', 'System name', 'The application title shown in the browser tab.', null, 30],
            'logo_path'          => ['', 'branding', 'string', 'University logo', 'Upload a PNG or SVG. Leave empty to show the lettermark placeholder.', null, 10],
            'login_image_path'    => ['', 'branding', 'string', 'Sign-in image', 'A photograph shown behind the sign-in panel.', null, 20],
            'login_image_overlay' => ['62', 'branding', 'int', 'Sign-in image overlay', 'How strongly the institutional colour is laid over the photograph, 0 to 100.', null, 30],
            'timezone'           => ['Africa/Accra', 'general', 'select', 'Timezone', 'All appointment times are shown in this timezone.', 'Africa/Accra;Africa/Lagos;Africa/Nairobi;Africa/Johannesburg;Europe/London;UTC', 50],
            'date_format'        => ['l, j F Y', 'general', 'select', 'Date format', 'How dates are written throughout the system.', 'l\, j F Y|Monday, 17 August 2026;j M Y|17 Aug 2026;d/m/Y|17/08/2026;Y-m-d|2026-08-17', 60],
            'time_format'        => ['h:i A', 'general', 'select', 'Time format', 'Twelve-hour or twenty-four-hour clock.', 'h:i A|02:30 PM;H:i|14:30', 70],
            'contact_email'      => ['vc-office@vvu.edu.gh', 'general', 'string', 'Office email address', 'Published on the public portal and in emails.', null, 80],
            'contact_phone'      => ['0307 011 844', 'general', 'string', 'Office telephone', 'Published on the public portal.', null, 90],
            'office_address'     => ['Valley View University, Oyibi, Greater Accra, Ghana', 'general', 'text', 'Office address', 'Shown on the public portal and confirmation emails.', null, 100],
            'public_portal_open' => ['1', 'general', 'bool', 'Public appointment portal is open', 'Turn this off to stop accepting new public requests, for example during a long absence.', null, 110],
            'portal_closed_notice' => ['The Office of the Vice-Chancellor is not accepting new appointment requests at the moment. Please try again shortly or contact the office directly.', 'general', 'text', 'Message shown when the portal is closed', null, null, 120],

            // Appointments
            'reference_prefix'        => ['APT', 'appointment', 'string', 'Reference prefix', 'Appointment references look like APT-2026-000123.', null, 10],
            'default_duration'        => ['30', 'appointment', 'int', 'Default duration (minutes)', 'Used when a category does not specify its own duration.', null, 20],
            'min_notice_hours'        => ['24', 'appointment', 'int', 'Minimum notice (hours)', 'How far ahead a request must be made.', null, 30],
            'max_advance_days'        => ['120', 'appointment', 'int', 'Maximum advance booking (days)', 'How far into the future the public may request an appointment.', null, 40],
            'buffer_minutes'          => ['10', 'appointment', 'int', 'Buffer between meetings (minutes)', 'Protects the Vice-Chancellor from back-to-back meetings.', null, 50],
            'cancellation_notice_hours' => ['12', 'appointment', 'int', 'Cancellation notice (hours)', 'Visitors may cancel online up to this many hours before the meeting.', null, 60],
            'reschedule_notice_hours' => ['24', 'appointment', 'int', 'Reschedule notice (hours)', 'Visitors may request a new time up to this many hours before the meeting.', null, 70],
            'allow_visitor_cancel'    => ['1', 'appointment', 'bool', 'Visitors may cancel their own appointment', null, null, 80],
            'allow_visitor_reschedule'=> ['1', 'appointment', 'bool', 'Visitors may request a reschedule', null, null, 90],
            'block_slots_for_pending' => ['1', 'appointment', 'bool', 'Hold the slot while a request is pending', 'Recommended. Prevents several people requesting the same time.', null, 100],
            'max_visitors_per_appointment' => ['15', 'appointment', 'int', 'Maximum visitors in one party', null, null, 110],
            'waiting_list_enabled'    => ['1', 'appointment', 'bool', 'Offer a waiting list when a day is full', null, null, 120],
            'auto_approve_recurring'  => ['1', 'appointment', 'bool', 'Recurring office meetings are confirmed automatically', null, null, 130],
            'default_room_id'         => ['1', 'appointment', 'int', 'Default meeting room', 'Used when the office approves a request without choosing a room.', null, 140],

            // Notifications
            'email_enabled'            => ['1', 'notifications', 'bool', 'Send email notifications', null, null, 10],
            'sms_enabled'              => ['0', 'notifications', 'bool', 'Send SMS notifications', 'Requires SMS gateway credentials in the .env file.', null, 20],
            'whatsapp_enabled'         => ['0', 'notifications', 'bool', 'Send WhatsApp notifications', 'Requires WhatsApp Cloud API credentials in the .env file.', null, 30],
            'reminder_first_enabled'   => ['1', 'notifications', 'bool', 'Send the first reminder', null, null, 40],
            'reminder_first_hours'     => ['24', 'notifications', 'int', 'First reminder (hours before)', null, null, 50],
            'reminder_second_enabled'  => ['1', 'notifications', 'bool', 'Send the second reminder', null, null, 60],
            'reminder_second_hours'    => ['1', 'notifications', 'int', 'Second reminder (hours before)', null, null, 70],
            'notify_office_new_request'=> ['1', 'notifications', 'bool', 'Notify the office when a request arrives', null, null, 80],
            'notify_vc_daily_brief'    => ['1', 'notifications', 'bool', 'Send the Vice-Chancellor a daily schedule brief', 'Delivered by the scheduled task each morning.', null, 90],

            // Security
            'session_timeout_minutes' => ['45', 'security', 'int', 'Sign out after inactivity (minutes)', null, null, 10],
            'max_login_attempts'      => ['5', 'security', 'int', 'Failed sign-in attempts before lock-out', null, null, 20],
            'lockout_minutes'         => ['15', 'security', 'int', 'Lock-out duration (minutes)', null, null, 30],
            'require_2fa_admin'       => ['0', 'security', 'bool', 'Require two-step verification for administrators', 'Uses a one-time code sent by email.', null, 40],
            'audit_retention_days'    => ['1095', 'security', 'int', 'Keep activity log entries for (days)', 'Three years by default. Entries are never edited, only pruned.', null, 50],
        ];
    }

    private static function settings(): int
    {
        $count = 0;

        foreach (self::settingDefinitions() as $key => [$value, $group, $type, $label, $description, $options, $order]) {
            $count += self::ensure('settings', 'key', $key, [
                'key'         => $key,
                'value'       => $value,
                'group'       => $group,
                'type'        => $type,
                'label'       => $label,
                'description' => $description,
                'options'     => $options,
                'sort_order'  => $order,
                'created_at'  => self::now(),
                'updated_at'  => self::now(),
            ]) ? 1 : 0;
        }

        return $count;
    }

    // -------------------------------------------------------------- templates

    private static function templates(): int
    {
        $count = 0;

        foreach (TemplateLibrary::all() as $template) {
            $exists = Database::value(
                'SELECT COUNT(*) FROM notification_templates WHERE slug = ? AND channel = ?',
                [$template['slug'], $template['channel']]
            );

            if ((int) $exists === 0) {
                Database::insert('notification_templates', array_merge($template, [
                    'is_active'  => 1,
                    'is_system'  => 1,
                    'created_at' => self::now(),
                    'updated_at' => self::now(),
                ]));
                $count++;
            }
        }

        return $count;
    }
}
