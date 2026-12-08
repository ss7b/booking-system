<?php

namespace App\Domain\Availability\Services;

use App\Enums\BookingMode;
use App\Models\Business;
use App\Models\Location;
use App\Models\Service;
use App\Models\Staff;
use DateTimeImmutable;
use DateTimeZone;

final class StaffAvailabilitySummary
{
    public const MAX_STAFF_IDS = 50;

    public function __construct(private readonly AvailabilityService $availability) {}

    /**
     * @param  list<string>  $staffIds
     * @return list<array{staff_id: string, eligible: bool, next_slot: ?string}>
     */
    public function forStaffIds(Business $business, array $staffIds): array
    {
        $staffIds = array_map('strtolower', $staffIds);
        $businessId = $business->getKey();
        $staffById = Staff::query()
            ->where('business_id', $businessId)
            ->where('status', 'active')
            ->whereIn('id', $staffIds)
            ->with([
                'services' => fn ($services) => $services
                    ->where('services.business_id', $businessId)
                    ->where('services.is_active', true),
                'locations' => fn ($locations) => $locations
                    ->where('locations.business_id', $businessId)
                    ->where('locations.is_active', true)
                    ->wherePivot('is_active', true)
                    ->with(['services' => fn ($services) => $services
                        ->where('services.business_id', $businessId)
                        ->where('services.is_active', true)
                        ->wherePivot('booking_mode', BookingMode::StaffRequired->value)]),
            ])
            ->get()
            ->keyBy('id');

        $now = new DateTimeImmutable;
        $summaries = [];
        foreach ($staffIds as $id) {
            $staff = $staffById->get($id);
            $eligible = false;
            $next = null;

            if ($staff) {
                $serviceIds = $staff->services->modelKeys();
                foreach ($staff->locations as $location) {
                    foreach ($location->services->whereIn('id', $serviceIds) as $service) {
                        $eligible = true;
                        $slot = $this->firstSlot($business, $location, $service, $staff, $now);
                        if ($slot !== null && ($next === null || $slot < $next)) {
                            $next = $slot;
                        }
                    }
                }
            }

            $summaries[] = [
                'staff_id' => $id,
                'eligible' => $eligible,
                'next_slot' => $next?->format(DATE_ATOM),
            ];
        }

        return $summaries;
    }

    private function firstSlot(
        Business $business,
        Location $location,
        Service $service,
        Staff $staff,
        DateTimeImmutable $now,
    ): ?DateTimeImmutable {
        $zone = new DateTimeZone($location->timezone ?: $business->timezone);
        $today = $now->setTimezone($zone)->setTime(0, 0);
        // The booking form shows the current month and the following three months.
        $lastDay = $today->modify('first day of +4 months')->modify('-1 day');
        if ($service->max_advance_days !== null) {
            $lastDay = min($lastDay, $today->modify('+'.(int) $service->max_advance_days.' days'));
        }

        $assignment = $service->pivot;
        $day = $this->availability->forDate($business, $location, $service, $today->format('Y-m-d'), $staff, assignment: $assignment);
        if ($day['slots'] !== []) {
            return new DateTimeImmutable($day['slots'][0]['start']);
        }

        for ($from = $today->modify('+1 day'); $from <= $lastDay; $from = $until->modify('+1 day')) {
            $until = min($lastDay, $from->modify('+30 days'));
            $dates = $this->availability->forDateRange(
                $business,
                $location,
                $service,
                $from->format('Y-m-d'),
                $until->format('Y-m-d'),
                $staff,
                assignment: $assignment,
            );

            foreach ($dates as $date) {
                if (! $date['available']) {
                    continue;
                }

                $day = $this->availability->forDate($business, $location, $service, $date['date'], $staff, assignment: $assignment);
                if ($day['slots'] !== []) {
                    return new DateTimeImmutable($day['slots'][0]['start']);
                }
            }
        }

        return null;
    }
}
