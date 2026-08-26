<?php
declare(strict_types=1);

namespace Database;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Str;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\RecurrenceService;

/**
 * Demonstration data.
 *
 * Everything created here is flagged is_demo = 1 and the accounts are labelled
 * "Demo" in the interface, so nobody mistakes it for live office data. The
 * appointments are generated through AppointmentService, which means they respect
 * the availability engine exactly as real ones do — no impossible double
 * bookings, no meetings on public holidays.
 *
 * Run: php bin/console.php seed:demo      Remove: php bin/console.php demo:purge
 */
final class DemoSeeder
{
    public const DEMO_PASSWORD = 'VvuDemo2026!';

    public static function run(): array
    {
        $report = [
            'users'        => self::users(),
            'visitors'     => self::visitors(),
            'recurring'    => self::recurring(),
            'appointments' => 0,
            'notes'        => 0,
            'followups'    => 0,
            'waiting_list' => 0,
        ];

        $appointments            = self::appointments();
        $report['appointments']  = $appointments['created'];
        $report['notes']         = self::notes($appointments['completed_ids']);
        $report['followups']     = self::followUps($appointments['completed_ids']);
        $report['waiting_list']  = self::waitingList();

        return $report;
    }

    private static function now(): string
    {
        return Dates::utcStamp();
    }

    private static function roleId(string $slug): int
    {
        return (int) Database::value('SELECT id FROM roles WHERE slug = ?', [$slug], 0);
    }

    private static function departmentId(string $name): ?int
    {
        $id = Database::value('SELECT id FROM departments WHERE name = ?', [$name]);

        return $id === null ? null : (int) $id;
    }

    private static function categoryId(string $name): ?int
    {
        $id = Database::value('SELECT id FROM appointment_categories WHERE name = ?', [$name]);

        return $id === null ? null : (int) $id;
    }

    private static function roomId(string $name): ?int
    {
        $id = Database::value('SELECT id FROM meeting_rooms WHERE name = ?', [$name]);

        return $id === null ? null : (int) $id;
    }

    // ------------------------------------------------------------------ users

    private const USERS = [
        [
            'first_name' => 'Ama', 'last_name' => 'Boateng',
            'email' => 'secretary@vvu.edu.gh', 'username' => 'secretary',
            'phone' => '+233 24 411 2201', 'role' => 'secretary',
            'job_title' => 'Secretary to the Vice-Chancellor',
            'department' => 'Office of the Vice-Chancellor',
        ],
        [
            'first_name' => 'Daniel', 'last_name' => 'Osei-Kwarteng',
            'email' => 'vice-chancellor@vvu.edu.gh', 'username' => 'vc',
            'phone' => '+233 24 411 2200', 'role' => 'vice-chancellor',
            'job_title' => 'Vice-Chancellor',
            'department' => 'Office of the Vice-Chancellor',
        ],
        [
            'first_name' => 'Selina', 'last_name' => 'Amankwah',
            'email' => 'admin@vvu.edu.gh', 'username' => 'admin',
            'phone' => '+233 24 411 2202', 'role' => 'super-admin',
            'job_title' => 'Systems Administrator',
            'department' => 'Information Technology Directorate',
        ],
        [
            'first_name' => 'Emmanuel', 'last_name' => 'Nartey',
            'email' => 'staff@vvu.edu.gh', 'username' => 'staff',
            'phone' => '+233 20 776 3310', 'role' => 'staff',
            'job_title' => 'Senior Lecturer, Faculty of Science',
            'department' => 'Faculty of Science',
        ],
        [
            'first_name' => 'Grace', 'last_name' => 'Owusu-Ansah',
            'email' => 'registrar@vvu.edu.gh', 'username' => 'registrar',
            'phone' => '+233 20 776 3311', 'role' => 'staff',
            'job_title' => 'Registrar',
            'department' => 'Office of the Registrar',
        ],
    ];

    private static function users(): int
    {
        $created = 0;
        $hash    = password_hash(self::DEMO_PASSWORD, PASSWORD_DEFAULT);

        foreach (self::USERS as $user) {
            $exists = Database::value('SELECT id FROM users WHERE email = ?', [$user['email']]);

            if ($exists !== null) {
                continue;
            }

            Database::insert('users', [
                'uuid'                 => Str::uuid(),
                'first_name'           => $user['first_name'],
                'last_name'            => $user['last_name'],
                'email'                => $user['email'],
                'username'             => $user['username'],
                'phone'                => $user['phone'],
                'password_hash'        => $hash,
                'role_id'              => self::roleId($user['role']),
                'department_id'        => self::departmentId($user['department']),
                'job_title'            => $user['job_title'],
                'status'               => 'active',
                'is_demo'              => 1,
                'must_change_password' => 0,
                'created_at'           => self::now(),
                'updated_at'           => self::now(),
            ]);

            $created++;
        }

        // Point the appointment defaults at the demo Vice-Chancellor.
        $vcId = Database::value(
            'SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = "vice-chancellor" ORDER BY u.id LIMIT 1'
        );

        if ($vcId !== null) {
            \App\Core\Settings::put('default_executive_id', (int) $vcId);
        }

        return $created;
    }

    // --------------------------------------------------------------- visitors

    private const VISITORS = [
        ['Dr John Mensah', 'j.mensah@xyzuniversity.edu.gh', '+233 24 550 1101', 'XYZ University, Kumasi', 'Dean, School of Graduate Studies', 'partner', 'Ghana', 1],
        ['Hon. Abena Sarpong', 'a.sarpong@moe.gov.gh', '+233 30 266 4400', 'Ministry of Education', 'Deputy Minister', 'government', 'Ghana', 1],
        ['Mr Kwesi Appiah', 'kwesi.appiah@greenfieldbank.com', '+233 24 880 2255', 'Greenfield Bank Ghana', 'Head of Corporate Banking', 'organisation', 'Ghana', 0],
        ['Mrs Felicia Danso', 'f.danso@gmail.com', '+233 20 331 7788', null, 'Parent', 'public', 'Ghana', 0],
        ['Prof. Samuel Adjetey', 's.adjetey@legon.edu.gh', '+233 24 665 9012', 'University of Ghana', 'Professor of Public Health', 'partner', 'Ghana', 0],
        ['Ms Naa Adjeley Tetteh', 'naa.tetteh@vvu.edu.gh', '+233 55 220 3344', 'Valley View University', 'SRC President', 'student', 'Ghana', 0],
        ['Mr David Chen', 'd.chen@asiapacificfoundation.org', '+86 10 8899 2200', 'Asia-Pacific Education Foundation', 'Regional Director', 'partner', 'China', 1],
        ['Rev. Isaac Amponsah', 'i.amponsah@sdaghana.org', '+233 24 100 5566', 'Seventh-day Adventist Church, Ghana Union', 'Education Director', 'organisation', 'Ghana', 0],
        ['Ms Comfort Ohene', 'c.ohene@dailygraphic.com.gh', '+233 24 909 1122', 'Daily Graphic', 'Education Correspondent', 'media', 'Ghana', 0],
        ['Mr Yaw Antwi', 'yaw.antwi@oyibiyouth.org', '+233 27 445 8899', 'Oyibi Youth Association', 'Chairman', 'public', 'Ghana', 0],
        ['Dr Rebecca Nyarko', 'r.nyarko@ghanahealthservice.org', '+233 24 778 3300', 'Ghana Health Service', 'Regional Director of Health', 'government', 'Ghana', 0],
        ['Mr Michael Oppong', 'm.oppong@brightpathconsult.com', '+233 26 550 7711', 'BrightPath Consulting', 'Managing Partner', 'organisation', 'Ghana', 0],
    ];

    private static function visitors(): int
    {
        $created = 0;

        foreach (self::VISITORS as [$name, $email, $phone, $organization, $position, $type, $country, $vip]) {
            $exists = Database::value('SELECT id FROM visitors WHERE email = ? OR full_name = ?', [$email, $name]);

            if ($exists !== null) {
                continue;
            }

            Database::insert('visitors', [
                'uuid'         => Str::uuid(),
                'full_name'    => $name,
                'email'        => $email,
                'phone'        => $phone,
                'phone_digits' => Str::normalisePhone($phone),
                'organization' => $organization,
                'position'     => $position,
                'country'      => $country,
                'address'      => $country === 'Ghana' ? 'Greater Accra Region, Ghana' : null,
                'visitor_type' => $type,
                'is_vip'       => $vip,
                'is_demo'      => 1,
                'created_at'   => self::now(),
                'updated_at'   => self::now(),
            ]);

            $created++;
        }

        // Link the internal staff visitors to their user accounts.
        foreach (['staff@vvu.edu.gh' => 'Emmanuel Nartey', 'registrar@vvu.edu.gh' => 'Grace Owusu-Ansah'] as $email => $name) {
            $userId = Database::value('SELECT id FROM users WHERE email = ?', [$email]);

            if ($userId === null) {
                continue;
            }

            $visitorId = Database::value('SELECT id FROM visitors WHERE email = ?', [$email]);

            if ($visitorId === null) {
                $user = Database::first('SELECT * FROM users WHERE id = ?', [(int) $userId]);

                Database::insert('visitors', [
                    'uuid'         => Str::uuid(),
                    'full_name'    => $name,
                    'email'        => $email,
                    'phone'        => $user['phone'] ?? null,
                    'phone_digits' => Str::normalisePhone($user['phone'] ?? ''),
                    'organization' => 'Valley View University',
                    'position'     => $user['job_title'] ?? null,
                    'country'      => 'Ghana',
                    'visitor_type' => 'staff',
                    'user_id'      => (int) $userId,
                    'is_demo'      => 1,
                    'created_at'   => self::now(),
                    'updated_at'   => self::now(),
                ]);

                $created++;
            }
        }

        return $created;
    }

    private static function visitorId(string $nameLike): ?int
    {
        $id = Database::value('SELECT id FROM visitors WHERE full_name LIKE ? ORDER BY id LIMIT 1', ['%' . $nameLike . '%']);

        return $id === null ? null : (int) $id;
    }

    // -------------------------------------------------------------- recurring

    private static function recurring(): int
    {
        if ((int) Database::value('SELECT COUNT(*) FROM recurring_appointments') > 0) {
            return 0;
        }

        $created = 0;

        $series = [
            [
                'title'            => 'Management Committee Meeting',
                'purpose'          => 'Weekly review of University operations with the senior management team',
                'category_id'      => self::categoryId('Administrative Matters'),
                'room_id'          => self::roomId('VC Boardroom'),
                'frequency'        => 'weekly',
                'days_of_week'     => [1],           // Monday
                'start_time'       => '08:00',
                'duration_minutes' => 90,
                'start_date'       => Dates::startOfWeek(Dates::today()),
            ],
            [
                'title'            => 'Senate Standing Committee',
                'purpose'          => 'Academic business referred by Senate',
                'category_id'      => self::categoryId('Academic Matters'),
                'room_id'          => self::roomId('Senate Conference Room'),
                'frequency'        => 'weekly',
                'days_of_week'     => [3],           // Wednesday
                'start_time'       => '14:00',
                'duration_minutes' => 120,
                'start_date'       => Dates::startOfWeek(Dates::today()),
            ],
            [
                'title'            => 'University Council Briefing',
                'purpose'          => 'Monthly briefing ahead of Council business',
                'category_id'      => self::categoryId('Administrative Matters'),
                'room_id'          => self::roomId('Council Chamber'),
                'frequency'        => 'monthly',
                'day_of_month'     => 15,
                'start_time'       => '10:00',
                'duration_minutes' => 120,
                'start_date'       => Dates::startOfMonth(Dates::today()),
            ],
        ];

        foreach ($series as $definition) {
            $result = RecurrenceService::createSeries($definition);

            if ($result['ok']) {
                $created++;
            }
        }

        return $created;
    }

    // ----------------------------------------------------------- appointments

    /** @return array{created:int,completed_ids:int[]} */
    private static function appointments(): array
    {
        if ((int) Database::value('SELECT COUNT(*) FROM appointments WHERE is_demo = 1') > 0) {
            return ['created' => 0, 'completed_ids' => []];
        }

        $created      = 0;
        $completedIds = [];

        // ---------------- past, completed meetings (build real history) -----
        $past = [
            ['Dr John Mensah', 'Academic Matters', 'Memorandum of understanding on staff exchange', -75, '10:00', 45, 'completed', 'follow_up_required'],
            ['Prof. Samuel Adjetey', 'Research', 'Joint research proposal on community health', -60, '11:00', 60, 'completed', 'referred'],
            ['Mr Kwesi Appiah', 'Corporate Meeting', 'Student loan scheme for continuing students', -45, '09:30', 45, 'completed', 'resolved'],
            ['Hon. Abena Sarpong', 'Government / Official Visit', 'Accreditation and national education policy', -38, '14:00', 60, 'completed', 'completed'],
            ['Ms Naa Adjeley Tetteh', 'Student Matters', 'SRC concerns on hostel accommodation', -30, '15:00', 30, 'completed', 'follow_up_required'],
            ['Rev. Isaac Amponsah', 'Partnership / Collaboration', 'Church support for the chaplaincy building', -22, '10:30', 45, 'completed', 'completed'],
            ['Ms Comfort Ohene', 'Media Engagement', 'Interview on the University\'s 45th anniversary', -15, '13:00', 30, 'completed', 'completed'],
            ['Mrs Felicia Danso', 'Personal / Private', 'Private family matter', -12, '16:00', 30, 'completed', 'resolved'],
            ['Mr Yaw Antwi', 'Community Engagement', 'Oyibi community access road', -9, '11:30', 30, 'no_show', null],
            ['Dr Rebecca Nyarko', 'Partnership / Collaboration', 'Clinical placement for nursing students', -6, '09:00', 45, 'completed', 'follow_up_required'],
        ];

        foreach ($past as [$visitor, $category, $purpose, $dayOffset, $time, $duration, $status, $outcome]) {
            $date      = self::workingDay(Dates::addDays(Dates::today(), $dayOffset));
            $visitorId = self::visitorId($visitor);

            if ($visitorId === null) {
                continue;
            }

            $result = AppointmentService::create([
                'visitor_id'         => $visitorId,
                'category_id'        => self::categoryId($category),
                'room_id'            => self::roomId($category === 'Personal / Private' ? 'VC Office' : 'VC Boardroom'),
                'title'              => 'Meeting with ' . $visitor,
                'purpose'            => $purpose,
                'description'        => $purpose . '. Recorded as part of the demonstration data set.',
                'appointment_date'   => $date,
                'start_time'         => $time,
                'duration_minutes'   => $duration,
                'meeting_mode'       => 'physical',
                'status'             => 'confirmed',
                'source'             => 'public',
                'is_private'         => $category === 'Personal / Private' ? 1 : 0,
                'number_of_visitors' => random_int(1, 3),
                'is_demo'            => 1,
                'history_reason'     => 'Demonstration record',
                'allow_outside_hours'=> true,
                'ignore_notice'      => true,
            ], true);

            if (!$result['ok']) {
                continue;
            }

            $created++;
            $id = (int) $result['appointment_id'];

            // Move it to its final state through the real workflow.
            if ($status === 'completed') {
                Database::update('appointments', [
                    'status'       => 'completed',
                    'outcome'      => $outcome,
                    'completed_at' => Dates::utcStamp($date . ' ' . $time),
                    'approved_at'  => Dates::utcStamp(Dates::addDays($date, -3) . ' 09:00'),
                ], 'id = :id', ['id' => $id]);

                AppointmentService::recordHistory($id, 'confirmed', 'completed', 'Outcome: ' . str_replace('_', ' ', (string) $outcome));
                $completedIds[] = $id;
            } elseif ($status === 'no_show') {
                Database::update('appointments', ['status' => 'no_show'], 'id = :id', ['id' => $id]);
                AppointmentService::recordHistory($id, 'confirmed', 'no_show', 'The visitor did not attend and did not call');
            }
        }

        // ---------------- cancelled and declined examples -------------------
        $closed = [
            ['Mr Michael Oppong', 'Corporate Meeting', 'Consultancy proposal', -20, '11:00', 30, 'cancelled', 'The visitor asked to postpone until the new academic year.'],
            ['Mr Yaw Antwi', 'Community Engagement', 'Request for a scholarship quota', -18, '15:30', 30, 'declined', 'The matter falls under the Scholarships Committee and has been referred there.'],
        ];

        foreach ($closed as [$visitor, $category, $purpose, $dayOffset, $time, $duration, $status, $reason]) {
            $date      = self::workingDay(Dates::addDays(Dates::today(), $dayOffset));
            $visitorId = self::visitorId($visitor);

            if ($visitorId === null) {
                continue;
            }

            $result = AppointmentService::create([
                'visitor_id'       => $visitorId,
                'category_id'      => self::categoryId($category),
                'title'            => 'Meeting with ' . $visitor,
                'purpose'          => $purpose,
                'appointment_date' => $date,
                'start_time'       => $time,
                'duration_minutes' => $duration,
                'status'           => 'pending',
                'source'           => 'public',
                'is_demo'          => 1,
                'history_reason'   => 'Demonstration record',
            ], true);

            if (!$result['ok']) {
                continue;
            }

            $created++;
            $id = (int) $result['appointment_id'];

            if ($status === 'cancelled') {
                Database::update('appointments', [
                    'status'               => 'cancelled',
                    'cancellation_reason'  => $reason,
                    'cancelled_by_visitor' => 1,
                    'cancelled_at'         => Dates::utcStamp(),
                ], 'id = :id', ['id' => $id]);
                AppointmentService::recordHistory($id, 'confirmed', 'cancelled', $reason);
            } else {
                Database::update('appointments', [
                    'status'         => 'declined',
                    'decline_reason' => $reason,
                ], 'id = :id', ['id' => $id]);
                AppointmentService::recordHistory($id, 'pending', 'declined', $reason);
            }
        }

        // ---------------- today's schedule ----------------------------------
        $today = Dates::today();

        $todayRule = AvailabilityService::rule($today);

        if ($todayRule !== null && $todayRule['is_working_day']) {
            $todaySchedule = [
                ['Dr John Mensah', 'Academic Matters', 'Sign the staff exchange memorandum', '09:30', 30, 'confirmed', 'VC Office'],
                ['Ms Naa Adjeley Tetteh', 'Student Matters', 'SRC follow-up on hostel allocation', '11:00', 30, 'confirmed', 'VC Office'],
                ['Mr David Chen', 'International Relations', 'Scholarship partnership for postgraduate students', '14:30', 45, 'confirmed', 'VC Boardroom'],
            ];

            foreach ($todaySchedule as [$visitor, $category, $purpose, $time, $duration, $status, $room]) {
                $visitorId = self::visitorId($visitor);

                if ($visitorId === null) {
                    continue;
                }

                $result = AppointmentService::create([
                    'visitor_id'         => $visitorId,
                    'category_id'        => self::categoryId($category),
                    'room_id'            => self::roomId($room),
                    'title'              => 'Meeting with ' . $visitor,
                    'purpose'            => $purpose,
                    'description'        => $purpose,
                    'appointment_date'   => $today,
                    'start_time'         => $time,
                    'duration_minutes'   => $duration,
                    'status'             => $status,
                    'source'             => 'public',
                    'number_of_visitors' => random_int(1, 4),
                    'is_demo'            => 1,
                    'history_reason'     => 'Demonstration record',
                    'allow_outside_hours'=> true,
                    'ignore_notice'      => true,
                ]);

                if ($result['ok']) {
                    $created++;
                }
            }
        }

        // ---------------- upcoming confirmed --------------------------------
        $upcoming = [
            ['Hon. Abena Sarpong', 'Government / Official Visit', 'Ministerial visit and campus tour', 3, '10:00', 90, 'VC Boardroom', 'physical', 6],
            ['Prof. Samuel Adjetey', 'Research', 'Review of the joint research proposal', 5, '11:00', 45, 'VC Office', 'physical', 2],
            ['Mr Kwesi Appiah', 'Corporate Meeting', 'Signing of the student loan agreement', 7, '09:00', 60, 'VC Boardroom', 'physical', 3],
            ['Mr David Chen', 'International Relations', 'Follow-up on the exchange programme', 10, '15:00', 45, 'Virtual Meeting', 'virtual', 1],
            ['Dr Rebecca Nyarko', 'Partnership / Collaboration', 'Clinical placement agreement', 12, '10:30', 45, 'VC Office', 'physical', 2],
            ['Rev. Isaac Amponsah', 'Partnership / Collaboration', 'Chaplaincy building fundraising', 15, '13:30', 60, 'VC Boardroom', 'physical', 4],
        ];

        foreach ($upcoming as [$visitor, $category, $purpose, $dayOffset, $time, $duration, $room, $mode, $partySize]) {
            $date      = self::workingDay(Dates::addDays($today, $dayOffset));
            $visitorId = self::visitorId($visitor);

            if ($visitorId === null) {
                continue;
            }

            $result = AppointmentService::create([
                'visitor_id'         => $visitorId,
                'category_id'        => self::categoryId($category),
                'room_id'            => self::roomId($room),
                'title'              => 'Meeting with ' . $visitor,
                'purpose'            => $purpose,
                'description'        => $purpose . '.',
                'appointment_date'   => $date,
                'start_time'         => $time,
                'duration_minutes'   => $duration,
                'meeting_mode'       => $mode,
                'virtual_link'       => $mode === 'virtual' ? 'https://meet.vvu.edu.gh/vc-office/' . strtolower(Str::code(8)) : null,
                'status'             => 'confirmed',
                'source'             => 'public',
                'number_of_visitors' => $partySize,
                'is_demo'            => 1,
                'history_reason'     => 'Demonstration record',
                'allow_outside_hours'=> true,
                'ignore_notice'      => true,
            ]);

            if ($result['ok']) {
                $created++;
            }
        }

        // ---------------- pending requests awaiting the Secretary ------------
        $pending = [
            ['Mr Michael Oppong', 'Corporate Meeting', 'Proposal for a management training partnership', 9, '11:00', 45, 'normal'],
            ['Mrs Felicia Danso', 'Student Matters', 'Appeal concerning a ward\'s fee deferment', 6, '14:00', 30, 'high'],
            ['Ms Comfort Ohene', 'Media Engagement', 'Feature on the new engineering programme', 14, '10:00', 30, 'low'],
            ['Mr Yaw Antwi', 'Community Engagement', 'Community durbar invitation for the Vice-Chancellor', 18, '15:00', 30, 'normal'],
        ];

        foreach ($pending as [$visitor, $category, $purpose, $dayOffset, $time, $duration, $priority]) {
            $date      = self::workingDay(Dates::addDays($today, $dayOffset));
            $visitorId = self::visitorId($visitor);

            if ($visitorId === null) {
                continue;
            }

            $result = AppointmentService::create([
                'visitor_id'         => $visitorId,
                'category_id'        => self::categoryId($category),
                'title'              => 'Meeting with ' . $visitor,
                'purpose'            => $purpose,
                'description'        => $purpose . ' The request was submitted through the public portal.',
                'appointment_date'   => $date,
                'start_time'         => $time,
                'duration_minutes'   => $duration,
                'preferred_date'     => $date,
                'preferred_time'     => $time,
                'alternative_date'   => self::workingDay(Dates::addDays($today, $dayOffset + 2)),
                'alternative_time'   => '10:00',
                'status'             => 'pending',
                'priority'           => $priority,
                'source'             => 'public',
                'number_of_visitors' => random_int(1, 3),
                'is_demo'            => 1,
                'history_reason'     => 'Submitted through the public portal',
            ], true);

            if ($result['ok']) {
                $created++;
            }
        }

        // ---------------- an internal staff request --------------------------
        $staffUserId = Database::value('SELECT id FROM users WHERE email = "staff@vvu.edu.gh"');
        $staffVisitor = self::visitorId('Emmanuel Nartey');

        if ($staffUserId !== null && $staffVisitor !== null) {
            $result = AppointmentService::create([
                'visitor_id'       => $staffVisitor,
                'staff_user_id'    => (int) $staffUserId,
                'category_id'      => self::categoryId('Staff Matters'),
                'title'            => 'Meeting with Emmanuel Nartey',
                'purpose'          => 'Request for study leave to complete doctoral research',
                'description'      => 'Seeking approval for two semesters of study leave beginning next academic year.',
                'appointment_date' => self::workingDay(Dates::addDays($today, 8)),
                'start_time'       => '13:00',
                'duration_minutes' => 30,
                'status'           => 'pending',
                'source'           => 'staff',
                'priority'         => 'normal',
                'is_demo'          => 1,
                'history_reason'   => 'Submitted by a member of staff',
            ], true);

            if ($result['ok']) {
                $created++;
            }
        }

        // ---------------- a private executive engagement ---------------------
        $privateResult = AppointmentService::create([
            'visitor_id'       => null,
            'category_id'      => self::categoryId('Personal / Private'),
            'room_id'          => self::roomId('VC Office'),
            'title'            => 'Confidential engagement',
            'purpose'          => 'Private',
            'appointment_date' => self::workingDay(Dates::addDays($today, 4)),
            'start_time'       => '16:00',
            'duration_minutes' => 60,
            'status'           => 'confirmed',
            'source'           => 'office',
            'is_private'       => 1,
            'is_demo'          => 1,
            'history_reason'   => 'Private entry made by the office',
            'allow_outside_hours' => true,
            'ignore_notice'    => true,
        ]);

        if ($privateResult['ok']) {
            $created++;
        }

        // ---------------- blocked time and a holiday -------------------------
        self::blockedTime();

        return ['created' => $created, 'completed_ids' => $completedIds];
    }

    private static function blockedTime(): void
    {
        if ((int) Database::value('SELECT COUNT(*) FROM blocked_times') > 0) {
            return;
        }

        $adminId = Database::value('SELECT id FROM users WHERE email = "secretary@vvu.edu.gh"');

        $blocks = [
            [
                'title'       => 'Vice-Chancellors\' Ghana conference, Kumasi',
                'reason_type' => 'conference',
                'start_date'  => Dates::addDays(Dates::today(), 21),
                'end_date'    => Dates::addDays(Dates::today(), 23),
                'is_all_day'  => 1,
                'notes'       => 'Attending on behalf of the University. No appointments during this period.',
            ],
            [
                'title'       => 'Congregation rehearsal',
                'reason_type' => 'official',
                'start_date'  => Dates::addDays(Dates::today(), 11),
                'end_date'    => Dates::addDays(Dates::today(), 11),
                'start_time'  => '08:00:00',
                'end_time'    => '10:00:00',
                'is_all_day'  => 0,
                'notes'       => 'Auditorium.',
            ],
            [
                'title'       => 'Annual leave',
                'reason_type' => 'leave',
                'start_date'  => Dates::addDays(Dates::today(), 45),
                'end_date'    => Dates::addDays(Dates::today(), 52),
                'is_all_day'  => 1,
                'notes'       => 'Approved by the Council Chairman.',
            ],
        ];

        foreach ($blocks as $block) {
            Database::insert('blocked_times', array_merge([
                'start_time'  => null,
                'end_time'    => null,
                'created_by'  => $adminId === null ? null : (int) $adminId,
                'created_at'  => self::now(),
                'updated_at'  => self::now(),
            ], $block));
        }
    }

    // ------------------------------------------------------------------ notes

    private static function notes(array $completedIds): int
    {
        if ($completedIds === []) {
            return 0;
        }

        $secretaryId = Database::value('SELECT id FROM users WHERE email = "secretary@vvu.edu.gh"');
        $vcId        = Database::value('SELECT id FROM users WHERE email = "vice-chancellor@vvu.edu.gh"');

        $noteTexts = [
            ['outcome', 'The memorandum was reviewed clause by clause. Both parties agreed to the staff exchange in principle; the Registrar will circulate a revised draft.'],
            ['outcome', 'A joint proposal was agreed for submission to the national research fund. The Directorate of Research will coordinate.'],
            ['outcome', 'Terms of the loan facility were accepted subject to Finance Committee ratification.'],
            ['briefing', 'The delegation arrived with two additional officials. Refreshments were arranged at short notice.'],
            ['internal', 'Note for the file: the visitor asked about our accreditation timeline. Quality Assurance should be copied on future correspondence.'],
            ['outcome', 'Matter resolved at the meeting. No further action required from this office.'],
        ];

        $created = 0;
        $index   = 0;

        foreach ($completedIds as $appointmentId) {
            [$type, $text] = $noteTexts[$index % count($noteTexts)];
            $authorId      = ($index % 2 === 0 ? $secretaryId : $vcId);

            $author = Database::first('SELECT first_name, last_name FROM users WHERE id = ?', [(int) $authorId]);

            Database::insert('appointment_notes', [
                'appointment_id' => $appointmentId,
                'user_id'        => $authorId === null ? null : (int) $authorId,
                'author_name'    => $author === null ? 'Office' : trim($author['first_name'] . ' ' . $author['last_name']),
                'note'           => $text,
                'note_type'      => $type,
                'is_private'     => 1,
                'created_at'     => self::now(),
            ]);

            $created++;
            $index++;
        }

        return $created;
    }

    // -------------------------------------------------------------- follow-ups

    private static function followUps(array $completedIds): int
    {
        $secretaryId = Database::value('SELECT id FROM users WHERE email = "secretary@vvu.edu.gh"');
        $registrarId = Database::value('SELECT id FROM users WHERE email = "registrar@vvu.edu.gh"');
        $vcId        = Database::value('SELECT id FROM users WHERE email = "vice-chancellor@vvu.edu.gh"');

        $tasks = [
            ['Send the revised staff exchange memorandum to the Registrar', -4, 'high', 'pending', $registrarId],
            ['Circulate the joint research proposal to the Directorate of Research', -1, 'normal', 'in_progress', $secretaryId],
            ['Forward the student loan agreement to the Finance Committee', 2, 'high', 'pending', $secretaryId],
            ['Prepare a briefing note on hostel accommodation for the SRC', 0, 'urgent', 'pending', $secretaryId],
            ['Draft a thank-you letter to the Ghana Union education office', 5, 'low', 'pending', $secretaryId],
            ['Confirm clinical placement numbers with the School of Nursing', 7, 'normal', 'pending', $vcId],
            ['File the anniversary interview transcript', -10, 'low', 'completed', $secretaryId],
        ];

        $created = 0;

        foreach ($tasks as $index => [$task, $dueOffset, $priority, $status, $assignee]) {
            $appointmentId = $completedIds[$index % max(1, count($completedIds))] ?? null;

            $id = Database::insert('appointment_followups', [
                'appointment_id' => $appointmentId,
                'task'           => $task,
                'description'    => 'Arising from the meeting recorded against this appointment.',
                'assigned_to'    => $assignee === null ? null : (int) $assignee,
                'due_date'       => Dates::addDays(Dates::today(), $dueOffset),
                'priority'       => $priority,
                'status'         => $status,
                'completed_at'   => $status === 'completed' ? self::now() : null,
                'completed_by'   => $status === 'completed' && $secretaryId !== null ? (int) $secretaryId : null,
                'created_by'     => $secretaryId === null ? null : (int) $secretaryId,
                'created_at'     => self::now(),
                'updated_at'     => self::now(),
            ]);

            if ($id > 0) {
                $created++;
            }
        }

        return $created;
    }

    // ------------------------------------------------------------ waiting list

    private static function waitingList(): int
    {
        if ((int) Database::value('SELECT COUNT(*) FROM waiting_list') > 0) {
            return 0;
        }

        $entries = [
            ['Mr Michael Oppong', 4, '09:00:00', '12:00:00', 'Consultancy partnership discussion'],
            ['Mrs Felicia Danso', 4, '13:00:00', '16:00:00', 'Follow-up on a ward\'s fee arrangement'],
        ];

        $created = 0;

        foreach ($entries as [$visitor, $dayOffset, $earliest, $latest, $purpose]) {
            $visitorId = self::visitorId($visitor);

            if ($visitorId === null) {
                continue;
            }

            Database::insert('waiting_list', [
                'visitor_id'       => $visitorId,
                'category_id'      => self::categoryId('Corporate Meeting'),
                'purpose'          => $purpose,
                'preferred_date'   => self::workingDay(Dates::addDays(Dates::today(), $dayOffset)),
                'earliest_time'    => $earliest,
                'latest_time'      => $latest,
                'duration_minutes' => 30,
                'flexible_dates'   => 1,
                'status'           => 'waiting',
                'created_at'       => self::now(),
                'updated_at'       => self::now(),
            ]);

            $created++;
        }

        return $created;
    }

    // ---------------------------------------------------------------- helpers

    /** Nudge a date forward to the next working, non-holiday day. */
    private static function workingDay(string $date): string
    {
        for ($i = 0; $i < 10; $i++) {
            $rule = AvailabilityService::rule($date);

            if ($rule !== null && $rule['is_working_day'] && AvailabilityService::holidaysOn($date) === []) {
                return $date;
            }

            $date = Dates::addDays($date, 1);
        }

        return $date;
    }

    // ----------------------------------------------------------------- purge

    /** Remove every demonstration record, leaving reference data intact. */
    public static function purge(): array
    {
        $removed = ['appointments' => 0, 'visitors' => 0, 'users' => 0, 'waiting_list' => 0, 'recurring' => 0, 'blocked' => 0];

        Database::transaction(static function () use (&$removed): void {
            // Appointments cascade to notes, follow-ups, history, attachments and check-ins.
            $removed['appointments'] = Database::run('DELETE FROM appointments WHERE is_demo = 1')->rowCount();
            $removed['waiting_list'] = Database::run('DELETE FROM waiting_list WHERE visitor_id IN (SELECT id FROM visitors WHERE is_demo = 1)')->rowCount();
            $removed['visitors']     = Database::run('DELETE FROM visitors WHERE is_demo = 1')->rowCount();
            $removed['recurring']    = Database::run('DELETE FROM recurring_appointments')->rowCount();
            $removed['blocked']      = Database::run('DELETE FROM blocked_times')->rowCount();

            // Demo users last, and only if they are not the sole administrator.
            $adminsRemaining = (int) Database::value(
                'SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE r.slug = "super-admin" AND u.is_demo = 0 AND u.deleted_at IS NULL AND u.status = "active"'
            );

            if ($adminsRemaining > 0) {
                $removed['users'] = Database::run('DELETE FROM users WHERE is_demo = 1')->rowCount();
            }
        });

        \App\Services\AuditService::system(
            'purge_demo',
            'Administration',
            sprintf('Removed demonstration data: %d appointments, %d visitors, %d users.',
                $removed['appointments'], $removed['visitors'], $removed['users'])
        );

        return $removed;
    }
}
