<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PublishedAssets
{
    /**
     * A public upload must still be referenced by published content. The cache key
     * includes lightweight table versions, so changes take effect immediately
     * without rescanning all content for every GET /uploads/{name} request.
     */
    public static function contains(string $url): bool
    {
        return isset(Cache::remember('published-upload-assets:'.self::version(), now()->addDay(), function (): array {
            $urls = [];
            $add = static function (mixed $value) use (&$urls): void {
                foreach (preg_split('/\R/', (string) $value) ?: [] as $candidate) {
                    $candidate = trim($candidate);
                    if ($candidate !== '') {
                        $urls[$candidate] = true;
                    }
                }
            };
            $add(DB::table('SiteSettings')->where('id', 'settings')->value('logoUrl'));
            foreach (DB::table('managed_pages')->whereNull('deleted_at')->whereNotNull('published')->pluck('published') as $json) {
    $decoded = ManagedContent::decode($json);

    array_walk_recursive($decoded, static function ($value) use ($add): void {
        $add($value);
    });
}
            foreach ([
                'DocumentItem' => ['href'], 'Announcement' => ['href'], 'RisetGrup' => ['roadmapHref', 'logoUrl'],
                'Staff' => ['photoUrl'], 'Kegiatan' => ['foto'], 'QuickAccessLink' => ['href'],
                'HubCard' => ['href'], 'TautanPengusulan' => ['href'],
            ] as $table => $fields) {
                $context = match ($table) { 'DocumentItem' => ['section', 'periodeId', 'skemaId'], 'HubCard' => ['hub'], default => [] };
                foreach (DB::table($table)->whereNull('deletedAt')->where('published', true)->get([...$fields, ...$context]) as $row) {
                    if (self::contextVisible($table, $row)) {
                        foreach ($fields as $field) { $add($row->$field); }
                    }
                }
            }
            return $urls;
        })[$url]);
    }

    private static function version(): string
{
    $tables = [
        'managed_pages' => [
            'id', 'published', 'deleted_at', 'updated_at',
        ],
        'SiteSettings' => [
            'id', 'logoUrl', 'updatedAt',
        ],
        'DocumentItem' => [
            'id', 'href', 'section', 'periodeId', 'skemaId',
            'deletedAt', 'published', 'updatedAt',
        ],
        'Announcement' => [
            'id', 'href', 'deletedAt', 'published', 'updatedAt',
        ],
        'RisetGrup' => [
            'id', 'roadmapHref', 'logoUrl', 'deletedAt', 'published',
        ],
        'Staff' => [
            'id', 'photoUrl', 'deletedAt', 'published',
        ],
        'Kegiatan' => [
            'id', 'foto', 'deletedAt', 'published', 'updatedAt',
        ],
        'QuickAccessLink' => [
            'id', 'href', 'deletedAt', 'published',
        ],
        'HubCard' => [
            'id', 'hub', 'href', 'deletedAt', 'published',
        ],
        'TautanPengusulan' => [
            'id', 'href', 'deletedAt', 'published',
        ],
        'AcaraSkema' => [
            'id', 'acara', 'periodeId', 'deletedAt', 'published', 'updatedAt',
        ],
        'AcaraPeriode' => [
            'id', 'acara', 'deletedAt', 'published', 'updatedAt',
        ],
    ];

    $version = [];

    foreach ($tables as $table => $expectedColumns) {
        if (! Schema::hasTable($table)) {
            $version[$table] = null;
            continue;
        }

        $availableColumns = Schema::getColumnListing($table);

        $columns = array_values(array_intersect(
            $expectedColumns,
            $availableColumns
        ));

        if ($columns === []) {
            $version[$table] = null;
            continue;
        }

        $query = DB::table($table)->select($columns);

        if (in_array('id', $columns, true)) {
            $query->orderBy('id');
        }

        $rows = $query->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $version[$table] = hash(
            'sha256',
            json_encode($rows, JSON_THROW_ON_ERROR)
        );
    }

    return sha1(json_encode($version, JSON_THROW_ON_ERROR));
}

    public static function contextVisible(string $table, object $row): bool
    {
        $paths = match ($table) {
            'DocumentItem' => [match ($row->section) {
                'profil-media' => '/profil',
                'home-media', 'home-links', 'home-prodi' => '/',
                'repository' => '/repository',
                'monev', 'semhas', 'ki', 'panduan' => '/layanan/'.$row->section,
                'luaran', 'laporan-keuangan', 'mitra', 'kegiatan', 'sinta', 'tkt' => '/informasi/'.$row->section,
                default => null,
            }],
            'Announcement' => ['/informasi/pengumuman'],
            'RisetGrup' => ['/riset-grup'],
            'Staff' => ['/hubungi'],
            'Kegiatan' => ['/informasi/kegiatan'],
            'HubCard' => ['/'.$row->hub],
            'QuickAccessLink', 'TautanPengusulan' => ['/'],
            default => [],
        };
        $visible = false;
        foreach ($paths as $path) {
            if ($path !== null && ManagedContent::page($path)?->published !== null) {
                $visible = true;
                break;
            }
        }
        if (! $visible) {
            return false;
        }
        if ($table !== 'DocumentItem' || ! in_array($row->section, ['monev', 'semhas'], true) || $row->skemaId === null) {
            return true;
        }

        return DB::table('AcaraSkema as scheme')
            ->join('AcaraPeriode as period', 'period.id', '=', 'scheme.periodeId')
            ->where('scheme.id', $row->skemaId)->where('period.id', $row->periodeId)
            ->where('scheme.acara', $row->section)->where('period.acara', $row->section)
            ->whereNull('scheme.deletedAt')->whereNull('period.deletedAt')
            ->where('scheme.published', true)->where('period.published', true)->exists();
    }
}
