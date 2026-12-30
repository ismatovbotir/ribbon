<?php

namespace App\Services;

use App\Exceptions\CompanyRegistryUnavailable;
use App\Models\Region;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Company details by INN from hippo.uz (GET {HIPPO_URL}/company/get/{inn}).
 * Only the fields below are kept: the answer also holds bank accounts and the
 * director's personal numbers, which must not be stored, cached or logged.
 * Found companies are cached for a day, unknown INNs for 10 minutes.
 */
class CompanyRegistry
{
    /** Region code (the district id without its last two digits) => regions.name uz. */
    private const REGIONS = [
        '03' => 'Andijon viloyati', '06' => 'Buxoro viloyati', '08' => 'Jizzax viloyati', '10' => 'Qashqadaryo viloyati',
        '12' => 'Navoiy viloyati', '14' => 'Namangan viloyati', '18' => 'Samarqand viloyati', '22' => 'Surxondaryo viloyati',
        '24' => 'Sirdaryo viloyati', '26' => 'Toshkent shahri', '27' => 'Toshkent viloyati', '30' => "Farg'ona viloyati",
        '33' => 'Xorazm viloyati', '35' => "Qoraqalpog'iston Respublikasi",
    ];

    /**
     * Null when no company has this INN.
     *
     * @return array{inn: string, name: string, director: ?string, address: ?string, district: ?string, vat_code: ?string, vat_payer: ?bool, branches: array<int, array<string, mixed>>}|null
     *
     * @throws CompanyRegistryUnavailable
     */
    public function find(string $inn): ?array
    {
        $key = "hippo:company:v2:{$inn}";

        if (($cached = Cache::get($key)) !== null) {
            return $cached ?: null;
        }

        $company = $this->fetch($inn);
        Cache::put($key, $company ?? [], $company ? now()->addDay() : now()->addMinutes(10));

        return $company;
    }

    /** Our region for the register's district, or null if it isn't in our list. */
    public function regionFor(array $company): ?Region
    {
        $district = (string) $company['district'];
        $code = str_pad(substr($district, 0, -2), 2, '0', STR_PAD_LEFT);
        $name = strlen($district) >= 3 ? (self::REGIONS[$code] ?? null) : null;

        return $name ? Region::where('name->uz', $name)->first() : null;
    }

    private function fetch(string $inn): ?array
    {
        $config = config('services.hippo');
        $hasLogin = filled($config['username']) && filled($config['password']);

        if (blank($config['url']) || (blank($config['token']) && ! $hasLogin)) {
            Log::warning('hippo.uz is not configured (HIPPO_* in .env)');

            throw new CompanyRegistryUnavailable('not configured');
        }

        try {
            $request = filled($config['token'])
                ? Http::withToken($config['token'], 'Basic')
                : Http::withBasicAuth($config['username'], $config['password']);

            $response = $request->acceptJson()->connectTimeout(3)->timeout(8)
                ->get(rtrim($config['url'], '/')."/company/get/{$inn}");
        } catch (ConnectionException $e) {
            Log::warning('hippo.uz is unreachable');

            throw new CompanyRegistryUnavailable('unreachable', 0, $e);
        }

        if ($response->status() === 404) {
            return null;
        }

        if ($response->failed()) {
            Log::warning('hippo.uz lookup failed', ['status' => $response->status()]);

            throw new CompanyRegistryUnavailable('status '.$response->status());
        }

        $text = fn (string $field): ?string => trim(html_entity_decode((string) $response->json($field), ENT_QUOTES)) ?: null;
        $name = $text('short_name') ?? $text('name');

        // An answer about some other INN must never be attached to this one.
        if (! $name || $text('inn') !== $inn) {
            return null;
        }

        return [
            'inn' => $inn,
            'name' => mb_substr($name, 0, 150),
            'director' => $text('director'),
            'address' => $text('address'),
            'district' => $text('district_id'),
            // The code is the status: a company without one is not a VAT payer.
            'vat_code' => $text('vat_reg_code'),
            'vat_payer' => array_key_exists('vat_reg_code', $response->json()) ? $text('vat_reg_code') !== null : null,
            'branches' => $this->branches($response->json('branches')),
        ];
    }

    /**
     * Open branches: place and map point only, never the staff's personal numbers.
     *
     * @return array<int, array{code: ?string, name: ?string, region: ?string, district: ?string, address: ?string, lat: ?float, lng: ?float}>
     */
    private function branches(mixed $branches): array
    {
        $text = fn (mixed $value): ?string => is_scalar($value) ? (mb_substr(trim(html_entity_decode((string) $value, ENT_QUOTES)), 0, 255) ?: null) : null;

        return collect(is_array($branches) ? $branches : [])
            ->filter(fn ($branch) => is_array($branch) && ! ($branch['is_deleted'] ?? false))
            ->take(50)
            ->map(function (array $branch) use ($text) {
                [$lat, $lng] = [$branch['latitude'] ?? null, $branch['longitude'] ?? null];
                $onMap = is_numeric($lat) && is_numeric($lng) && abs((float) $lat) <= 90 && abs((float) $lng) <= 180 && (float) $lat != 0;

                return [
                    'code' => $text($branch['code'] ?? null),
                    'name' => $text($branch['name'] ?? null),
                    'region' => $text($branch['region_name'] ?? null),
                    'district' => $text($branch['district_name'] ?? null),
                    'address' => $text($branch['address'] ?? null),
                    'lat' => $onMap ? (float) $lat : null,
                    'lng' => $onMap ? (float) $lng : null,
                ];
            })
            ->values()
            ->all();
    }
}
