<?php

namespace Database\Seeders;

use App\Enums\BookingMode;
use App\Enums\BookingStatus;
use App\Enums\BranchAccessScope;
use App\Enums\BusinessRole;
use App\Models\AvailabilityCalendar;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Business;
use App\Models\CalendarRule;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoBookingSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo clinic data can only be seeded in local or testing environments.');
        }

        DB::transaction(function (): void {
            $business = Business::query()->updateOrCreate(
                ['slug' => 'clinec-demo'],
                [
                    'name' => 'مجمع العافية الطبي',
                    'timezone' => 'Asia/Riyadh',
                    'default_currency' => 'SAR',
                    'is_active' => true,
                    'metadata' => ['business_type' => 'medical_clinic'],
                ],
            );

            $user = User::query()->updateOrCreate(
                ['email' => 'admin@example.test'],
                [
                    'name' => 'مدير مجمع العافية',
                    'password' => 'password',
                    'email_verified_at' => now(),
                    'is_active' => true,
                ],
            );
            $membership = [
                'role' => BusinessRole::Owner->value,
                'access_scope' => BranchAccessScope::All->value,
            ];
            $business->users()->updateExistingPivot($user->getKey(), $membership);
            $business->users()->syncWithoutDetaching([$user->getKey() => $membership]);

            $calendar = AvailabilityCalendar::query()
                ->where('business_id', $business->getKey())
                ->whereIn('name', ['Main Calendar', 'ساعات عمل الفرع الرئيسي'])
                ->first();
            $calendar ??= new AvailabilityCalendar(['business_id' => $business->getKey()]);
            $calendar->name = 'ساعات عمل الفرع الرئيسي';
            $calendar->timezone = 'Asia/Riyadh';
            $calendar->save();

            // Saudi clinic hours: Sunday through Thursday, plus a shorter Saturday shift.
            $openingHours = [
                0 => [['08:00:00', '12:00:00'], ['16:00:00', '22:00:00']],
                1 => [['08:00:00', '12:00:00'], ['16:00:00', '22:00:00']],
                2 => [['08:00:00', '12:00:00'], ['16:00:00', '22:00:00']],
                3 => [['08:00:00', '12:00:00'], ['16:00:00', '22:00:00']],
                4 => [['08:00:00', '12:00:00'], ['16:00:00', '22:00:00']],
                6 => [['09:00:00', '14:00:00']],
            ];

            // The calendar belongs to this demo dataset, so rebuild its weekly rules on each run.
            $calendar->rules()->delete();
            foreach ($openingHours as $dayOfWeek => $windows) {
                foreach ($windows as [$startTime, $endTime]) {
                    CalendarRule::query()->create([
                        'calendar_id' => $calendar->getKey(),
                        'day_of_week' => $dayOfWeek,
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                    ]);
                }
            }

            // The demo clinic intentionally has one branch only.
            $location = Location::query()->updateOrCreate(
                ['business_id' => $business->getKey(), 'slug' => 'main'],
                [
                    'calendar_id' => $calendar->getKey(),
                    'name' => 'الفرع الرئيسي - الرياض',
                    'timezone' => 'Asia/Riyadh',
                    'address' => 'حي الملقا، طريق أنس بن مالك، الرياض',
                    'phone' => '+966112345678',
                    'is_active' => true,
                    'metadata' => ['branch_type' => 'main'],
                ],
            );

            $doctorDefinitions = [
                'noura' => [
                    'name' => 'د. نورة العتيبي',
                    'email' => 'noura.alotaibi@example.test',
                    'phone' => '+966500000101',
                    'specialty' => 'طب الأسرة',
                    'license_number' => 'DEMO-MD-1001',
                ],
                'khalid' => [
                    'name' => 'د. خالد الحربي',
                    'email' => 'khalid.alharbi@example.test',
                    'phone' => '+966500000102',
                    'specialty' => 'طب الأطفال',
                    'license_number' => 'DEMO-MD-1002',
                ],
                'lama' => [
                    'name' => 'د. لمى السبيعي',
                    'email' => 'lama.alsubai@example.test',
                    'phone' => '+966500000103',
                    'specialty' => 'الأمراض الجلدية',
                    'license_number' => 'DEMO-MD-1003',
                ],
                'ahmad' => [
                    'name' => 'د. أحمد القحطاني',
                    'email' => 'ahmad.alqahtani@example.test',
                    'phone' => '+966500000104',
                    'specialty' => 'طب وجراحة الأسنان',
                    'license_number' => 'DEMO-MD-1004',
                ],
                'sara' => [
                    'name' => 'د. سارة المطيري',
                    'email' => 'sara@example.test',
                    'phone' => '+966500000105',
                    'specialty' => 'النساء والولادة',
                    'license_number' => 'DEMO-MD-1005',
                ],
                'yasser' => [
                    'name' => 'د. ياسر الشمري',
                    'email' => 'yasser.alshammari@example.test',
                    'phone' => '+966500000106',
                    'specialty' => 'الطب الباطني',
                    'license_number' => 'DEMO-MD-1006',
                ],
            ];

            $doctors = [];
            foreach ($doctorDefinitions as $key => $doctorData) {
                $doctor = Staff::query()->updateOrCreate(
                    ['business_id' => $business->getKey(), 'email' => $doctorData['email']],
                    [
                        'calendar_id' => $calendar->getKey(),
                        'name' => $doctorData['name'],
                        'slug' => 'doctor-'.$key,
                        'phone' => $doctorData['phone'],
                        'status' => 'active',
                        'metadata' => [
                            'specialty' => $doctorData['specialty'],
                            'license_number' => $doctorData['license_number'],
                        ],
                    ],
                );

                DB::table('staff_locations')->where('staff_id', $doctor->getKey())->delete();
                DB::table('staff_locations')->insert([
                    'staff_id' => $doctor->getKey(),
                    'location_id' => $location->getKey(),
                    'is_active' => true,
                ]);
                $doctors[$key] = $doctor;
            }

            $serviceDefinitions = [
                'general-consultation' => [
                    'name' => 'استشارة طب الأسرة',
                    'description' => 'فحص عام ومتابعة الحالات الصحية الشائعة والوقاية.',
                    'duration' => 30,
                    'price' => 15000,
                    'doctors' => ['noura'],
                ],
                'pediatrics' => [
                    'name' => 'استشارة طب الأطفال',
                    'description' => 'تقييم صحة الطفل ومتابعة النمو والتطعيمات.',
                    'duration' => 30,
                    'price' => 18000,
                    'doctors' => ['khalid'],
                ],
                'vaccination' => [
                    'name' => 'تطعيم الأطفال',
                    'description' => 'إعطاء التطعيمات ومراجعة سجل تطعيم الطفل.',
                    'duration' => 20,
                    'price' => 10000,
                    'doctors' => ['khalid'],
                ],
                'dermatology' => [
                    'name' => 'استشارة الأمراض الجلدية',
                    'description' => 'تشخيص ومتابعة الحالات الجلدية الشائعة.',
                    'duration' => 30,
                    'price' => 22000,
                    'doctors' => ['lama'],
                ],
                'dental-checkup' => [
                    'name' => 'فحص الأسنان',
                    'description' => 'فحص الأسنان واللثة ووضع خطة العلاج المناسبة.',
                    'duration' => 30,
                    'price' => 12000,
                    'doctors' => ['ahmad'],
                ],
                'dental-cleaning' => [
                    'name' => 'تنظيف الأسنان',
                    'description' => 'تنظيف الأسنان وإزالة الترسبات والجير.',
                    'duration' => 45,
                    'price' => 25000,
                    'doctors' => ['ahmad'],
                ],
                'dental-filling' => [
                    'name' => 'حشو الأسنان',
                    'description' => 'علاج التسوس وحشو الأسنان بعد الفحص.',
                    'duration' => 45,
                    'price' => 35000,
                    'doctors' => ['ahmad'],
                ],
                'womens-health' => [
                    'name' => 'استشارة النساء والولادة',
                    'description' => 'استشارات صحة المرأة والمتابعة الدورية.',
                    'duration' => 30,
                    'price' => 20000,
                    'doctors' => ['sara'],
                ],
                'internal-medicine' => [
                    'name' => 'استشارة الطب الباطني',
                    'description' => 'تقييم ومتابعة الأمراض المزمنة والحالات الباطنية.',
                    'duration' => 30,
                    'price' => 18000,
                    'doctors' => ['yasser'],
                ],
                'nutrition' => [
                    'name' => 'استشارة التغذية العلاجية',
                    'description' => 'تقييم العادات الغذائية وإعداد إرشادات غذائية مناسبة.',
                    'duration' => 30,
                    'price' => 16000,
                    'doctors' => ['noura', 'yasser'],
                ],
            ];

            $services = [];
            foreach ($serviceDefinitions as $slug => $serviceData) {
                $service = Service::query()->updateOrCreate(
                    ['business_id' => $business->getKey(), 'slug' => $slug],
                    [
                        'name' => $serviceData['name'],
                        'description' => $serviceData['description'],
                        'duration_minutes' => $serviceData['duration'],
                        'buffer_before_minutes' => 5,
                        'buffer_after_minutes' => 5,
                        'slot_interval_minutes' => 15,
                        'min_notice_minutes' => 60,
                        'max_advance_days' => 60,
                        'price_minor' => $serviceData['price'],
                        'currency' => 'SAR',
                        'is_active' => true,
                        'metadata' => ['category' => 'medical'],
                    ],
                );

                DB::table('service_locations')->where('service_id', $service->getKey())->delete();
                DB::table('service_locations')->insert([
                    'service_id' => $service->getKey(),
                    'location_id' => $location->getKey(),
                    'booking_mode' => BookingMode::StaffRequired->value,
                    'capacity' => 1,
                ]);
                $services[$slug] = $service;
            }

            foreach ($doctorDefinitions as $doctorKey => $doctorData) {
                $serviceIds = [];
                foreach ($serviceDefinitions as $slug => $serviceData) {
                    if (in_array($doctorKey, $serviceData['doctors'], true)) {
                        $serviceIds[] = $services[$slug]->getKey();
                    }
                }

                $doctorId = $doctors[$doctorKey]->getKey();
                DB::table('staff_services')->where('staff_id', $doctorId)->delete();
                if ($serviceIds !== []) {
                    DB::table('staff_services')->insert(array_map(
                        fn (string $serviceId): array => ['staff_id' => $doctorId, 'service_id' => $serviceId],
                        $serviceIds,
                    ));
                }
            }

            $patientDefinitions = [
                ['name' => 'ريم عبدالله', 'phone' => '+966500000001', 'email' => 'reem@example.test'],
                ['name' => 'محمد صالح', 'phone' => '+966500001002', 'email' => 'mohammed@example.test'],
                ['name' => 'نوف خالد', 'phone' => '+966500001003', 'email' => 'nouf@example.test'],
                ['name' => 'عبدالرحمن فهد', 'phone' => '+966500001004', 'email' => 'abdulrahman@example.test'],
                ['name' => 'هيا ناصر', 'phone' => '+966500001005', 'email' => 'haya@example.test'],
                ['name' => 'تركي عبدالله', 'phone' => '+966500001006', 'email' => 'turki@example.test'],
                ['name' => 'جود أحمد', 'phone' => '+966500001007', 'email' => 'joud@example.test'],
                ['name' => 'ليان محمد', 'phone' => '+966500001008', 'email' => 'layan@example.test'],
            ];

            $patients = [];
            foreach ($patientDefinitions as $index => $patientData) {
                $normalizedPhone = preg_replace('/\\D+/', '', $patientData['phone']);
                $patients[$index] = Customer::query()->updateOrCreate(
                    ['business_id' => $business->getKey(), 'normalized_phone' => $normalizedPhone],
                    [
                        'name' => $patientData['name'],
                        'phone' => $patientData['phone'],
                        'email' => $patientData['email'],
                    ],
                );
            }

            $appointments = [
                [1, -7, '09:00', 0, 'general-consultation', 'noura', BookingStatus::Completed, 'تمت الزيارة بنجاح.'],
                [2, -4, '10:00', 1, 'pediatrics', 'khalid', BookingStatus::Completed, 'مراجعة دورية للطفل.'],
                [3, -2, '17:00', 2, 'dental-checkup', 'ahmad', BookingStatus::Cancelled, 'تم إلغاء الموعد من المريض.'],
                [4, -1, '09:30', 3, 'dermatology', 'lama', BookingStatus::NoShow, 'لم يحضر المريض للموعد.'],
                [5, 1, '09:00', 4, 'general-consultation', 'noura', BookingStatus::Confirmed, 'موعد استشارة طب الأسرة.'],
                [6, 1, '10:00', 5, 'pediatrics', 'khalid', BookingStatus::Confirmed, 'موعد متابعة للأطفال.'],
                [7, 1, '17:00', 6, 'dental-checkup', 'ahmad', BookingStatus::Confirmed, 'فحص أولي للأسنان.'],
                [8, 2, '09:30', 7, 'dermatology', 'lama', BookingStatus::Confirmed, 'استشارة جلدية.'],
                [9, 2, '16:00', 0, 'womens-health', 'sara', BookingStatus::Confirmed, 'استشارة صحة المرأة.'],
                [10, 3, '10:30', 1, 'internal-medicine', 'yasser', BookingStatus::Confirmed, 'متابعة الطب الباطني.'],
                [11, 4, '17:00', 2, 'dental-cleaning', 'ahmad', BookingStatus::Confirmed, 'جلسة تنظيف الأسنان.'],
                [12, 5, '09:00', 3, 'vaccination', 'khalid', BookingStatus::Confirmed, 'موعد تطعيم الطفل.'],
                [13, 6, '16:30', 4, 'nutrition', 'noura', BookingStatus::Confirmed, 'استشارة تغذية علاجية.'],
            ];

            $now = CarbonImmutable::now('Asia/Riyadh');
            $today = $now->startOfDay();
            foreach ($appointments as [$number, $dayOffset, $time, $patientIndex, $serviceSlug, $doctorKey, $status, $notes]) {
                $start = $this->clinicDate($today, $dayOffset, $time)->setTimeFromTimeString($time);
                $service = $services[$serviceSlug];
                $end = $start->addMinutes($service->duration_minutes);
                $confirmationTime = $start->subDays(3);
                if ($confirmationTime->greaterThan($now)) {
                    $confirmationTime = $now;
                }

                $booking = Booking::query()->updateOrCreate(
                    ['reference' => sprintf('BK-DEMO-%06d', $number)],
                    [
                        'business_id' => $business->getKey(),
                        'location_id' => $location->getKey(),
                        'service_id' => $service->getKey(),
                        'staff_id' => $doctors[$doctorKey]->getKey(),
                        'customer_id' => $patients[$patientIndex]->getKey(),
                        'status' => $status,
                        'source' => 'demo',
                        'starts_at' => $start->utc(),
                        'ends_at' => $end->utc(),
                        'occupied_starts_at' => $start->subMinutes(5)->utc(),
                        'occupied_ends_at' => $end->addMinutes(5)->utc(),
                        'service_name_snapshot' => $service->name,
                        'duration_snapshot' => $service->duration_minutes,
                        'price_minor_snapshot' => $service->price_minor,
                        'currency_snapshot' => $service->currency,
                        'notes' => $notes,
                        'confirmed_at' => $confirmationTime->utc(),
                        'cancelled_at' => $status === BookingStatus::Cancelled ? $start->subDays(1)->utc() : null,
                        'completed_at' => $status === BookingStatus::Completed ? $end->utc() : null,
                    ],
                );

                $booking->histories()->delete();
                BookingStatusHistory::query()->create([
                    'booking_id' => $booking->getKey(),
                    'from_status' => null,
                    'to_status' => $status->value,
                    'actor_type' => 'system',
                    'reason' => 'بيانات تجريبية لعرض نظام العيادات.',
                ]);
            }
        });

        $this->command?->info('تم تجهيز بيانات مجمع العافية الطبي التجريبية.');
        $this->command?->line('المستخدم: admin@example.test / password');
        $this->command?->line('المنشأة: clinec-demo - فرع واحد في الرياض');
        $this->command?->line('الأطباء: 6 | الخدمات: 10 | المواعيد: 13');
    }

    private function clinicDate(CarbonImmutable $today, int $dayOffset, string $time): CarbonImmutable
    {
        $date = $today->addDays($dayOffset);
        $direction = $dayOffset < 0 ? -1 : 1;

        if ($dayOffset === 0) {
            $direction = 1;
        }

        while (
            $date->dayOfWeek === CarbonImmutable::FRIDAY
            || ($date->dayOfWeek === CarbonImmutable::SATURDAY && $time >= '14:00')
        ) {
            $date = $date->addDays($direction);
        }

        return $date;
    }
}
