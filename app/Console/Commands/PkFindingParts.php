<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 3B ekipman görünümü (2026-12-22): kayıtlı bulgulara parça bilgisini bir kez, elle hazırlanmış eşleme dosyasından yazar.
 * Dosya: "esleme" (bulgu id → parça anahtarları), varsa "parcalar" (geçerli anahtarlar). Bulgu metnine bakılmaz; yalnız
 * pk_findings.parts yazılır. Dosyada geçersiz bir satır varsa hiçbir şey yazılmaz.
 */
class PkFindingParts extends Command
{
    protected $signature = 'pk:finding-parts {file : Eşleme JSON dosyasının yolu} {--dry : Yazmadan yalnız raporla}';

    protected $description = 'Eşleme dosyasındaki parçaları bulgulara (pk_findings.parts) yazar';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($data['esleme'] ?? null)) {
            $this->error("Dosya okunamadı ya da içinde \"esleme\" yok: {$file}");

            return self::FAILURE;
        }
        $known = is_array($data['parcalar'] ?? null) ? array_keys($data['parcalar']) : null;

        $map = [];
        foreach ($data['esleme'] as $id => $parts) {
            $valid = ctype_digit((string) $id) && is_array($parts) && array_is_list($parts)
                && collect($parts)->every(fn ($part) => is_string($part) && $part !== '' && ($known === null || in_array($part, $known, true)));
            if (!$valid) {
                $this->error("Geçersiz satır, hiçbir şey yazılmadı: {$id} => " . json_encode($parts, JSON_UNESCAPED_UNICODE));

                return self::FAILURE;
            }
            $map[(int) $id] = $parts;
        }

        $found = DB::table('pk_findings')->whereIn('id', array_keys($map))->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $missing = array_values(array_diff(array_keys($map), $found));
        $dry = (bool) $this->option('dry');
        if (!$dry) {
            DB::transaction(function () use ($found, $map) {
                foreach ($found as $id) {
                    DB::table('pk_findings')->where('id', $id)->update(['parts' => json_encode($map[$id], JSON_UNESCAPED_UNICODE)]);
                }
            });
        }

        $this->info($dry ? 'Deneme, yazılmadı: ' . count($found) . ' bulgu güncellenecek.' : count($found) . ' bulgu güncellendi.');
        $this->line('Bulunamayan id: ' . ($missing ? implode(', ', $missing) : 'yok'));

        return self::SUCCESS;
    }
}
