<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Api\V1\PetController;
use App\Models\VetClinic;
use App\Services\Search\SearchQuery;
use App\Services\StoreHours;
use App\Support\StoreWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The vet clinics of the Pets app: the ones in it, and the ones that ask to be (AD-7). */
class ClinicDesk
{
    public const PER_PAGE = 30;

    /** Where this admin's own uploads are. Older clinics still use pictures that belong to Spots. */
    private const FILES = 'vet-clinic/';

    /** @param  array{show: string, pet: ?string, service: ?string, typed: string}  $with */
    public static function filtered(array $with): Builder
    {
        return VetClinic::status(VetClinic::STATUS_APPROVED)
            ->when($with['show'] !== 'all', fn ($query) => $query->where('is_active', $with['show'] === 'on'))
            ->when($with['pet'], fn ($query, $pet) => $query->whereJsonContains('species', $pet))
            ->when($with['service'], fn ($query, $service) => $query->whereJsonContains('services', $service))
            ->when($with['typed'] !== '', fn ($query) => self::named($query, $with['typed']));
    }

    public static function applications(string $show, string $typed = ''): Builder
    {
        return VetClinic::status($show === 'refused' ? VetClinic::STATUS_REJECTED : VetClinic::STATUS_PENDING)
            ->when($typed !== '', fn ($query) => self::named($query, $typed))->orderBy('id', $show === 'refused' ? 'desc' : 'asc');
    }

    private static function named(Builder $query, string $typed): Builder
    {
        foreach (SearchQuery::fromString($typed)->terms() as $word) {
            $query->where(fn ($any) => collect(['name', 'name_ar', 'address', 'phone', 'contact_name', 'contact_phone'])->each(fn ($column) => $any->orWhere($column, 'like', SearchQuery::contains($word))));
        }

        return $query;
    }

    /** What to look at before saying yes. @return list<array{0: string, 1: string}> tone and words */
    public static function look(VetClinic $clinic): array
    {
        $twin = VetClinic::where('id', '!=', $clinic->id)->where('status', '!=', VetClinic::STATUS_REJECTED)
            ->where(fn ($same) => $same->where('name', $clinic->name)->when($clinic->phone, fn ($or) => $or->orWhere('phone', $clinic->phone)))->first();

        return array_values(array_filter([
            !StoreDesk::zoneAt($clinic->latitude, $clinic->longitude) ? ['bad', __('admin.vc_look_zone')] : null,
            $twin ? ['warm', __('admin.vc_look_twin', ['name' => $twin->localizedName()])] : null,
            !$clinic->phone ? ['bad', __('admin.vc_look_phone')] : null,
            !array_filter(self::week($clinic)) ? ['warm', __('admin.vc_look_hours')] : null,
            !$clinic->logo ? ['warm', __('admin.look_logo')] : null,
        ]));
    }

    /** Yes or no to an application; a refused one can still get a yes. False when somebody else decided meanwhile. */
    public static function decide(int $clinic, bool $yes, ?string $note = null): bool
    {
        return DB::transaction(function () use ($clinic, $yes, $note) {
            $clinic = VetClinic::lockForUpdate()->findOrFail($clinic);
            if ($clinic->status === VetClinic::STATUS_APPROVED || (!$yes && !$clinic->isPending())) {
                return false;
            }

            return $clinic->update(['status' => $yes ? VetClinic::STATUS_APPROVED : VetClinic::STATUS_REJECTED, 'is_active' => $yes, 'review_note' => $yes ? $clinic->review_note : $note, 'reviewed_at' => now()]);
        });
    }

    /** day => null when nobody said, "closed", "all", or [from, to]. */
    public static function week(?VetClinic $clinic): array
    {
        $week = [];
        foreach (VetClinic::DAYS as $day) {
            $said = $clinic?->opening_hours[$day] ?? [];
            [$from, $to] = [$said['open'] ?? null, $said['close'] ?? null];
            $week[$day] = match (true) {
                VetClinic::isClosedFlag($said['closed'] ?? false) => 'closed',
                !$from || !$to => null,
                $from === '00:00' && $to === '23:59' => 'all',
                default => [$from, $to],
            };
        }

        return $week;
    }

    /** What the form says of the week, as the clinic keeps it. Null when it says nothing. */
    public static function hours(array $said): ?array
    {
        $week = [];
        foreach (VetClinic::DAYS as $day) {
            $week[$day] = match ($said[$day]['kind'] ?? '') {
                'closed' => ['open' => null, 'close' => null, 'closed' => '1'],
                'all' => ['open' => '00:00', 'close' => '23:59', 'closed' => ''],
                'hours' => ['open' => $said[$day]['open'], 'close' => $said[$day]['close'], 'closed' => ''],
                default => null,
            };
        }

        return array_filter($week) ?: null;
    }

    public static function dayName(string $day): string
    {
        return StoreWords::day((int) array_search($day, ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'], true));
    }

    public static function time(string|array|null $day): string
    {
        return match (true) {
            $day === null => '–',
            $day === 'closed' => __('panel.hours_closed'),
            $day === 'all' => StoreWords::hours(StoreHours::ALL_DAY),
            default => StoreWords::hours(['from' => $day[0], 'to' => $day[1]]),
        };
    }

    /** A chat with this number, when it is a mobile. */
    public static function chat(?string $phone): ?string
    {
        return ($number = PetController::whatsappNumber($phone)) ? "https://wa.me/$number" : null;
    }

    public static function forget(string|array|null $files): void
    {
        foreach (array_filter((array) $files, fn ($file) => $file && str_starts_with($file, self::FILES)) as $file) {
            Helpers::check_and_delete(dirname($file) . '/', basename($file));
        }
    }
}
