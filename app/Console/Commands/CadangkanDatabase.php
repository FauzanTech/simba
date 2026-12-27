<?php

namespace App\Console\Commands;

use App\Services\AuditService;
use App\Services\Pencadangan;
use Illuminate\Console\Command;
use Throwable;

class CadangkanDatabase extends Command
{
    protected $signature = 'simba:cadangkan';

    protected $description = 'Cadangkan database SIMBA ke berkas .sql.gz (jadwalkan harian lewat Windows Task Scheduler).';

    public function handle(): int
    {
        try {
            $r = Pencadangan::dariKonfigurasi()->buat();
        } catch (Throwable $e) {
            $this->error('Pencadangan gagal: ' . $e->getMessage());
            AuditService::catat('cadangan_gagal', 'sistem', null, null, ['galat' => mb_substr($e->getMessage(), 0, 300)]);

            return self::FAILURE;
        }

        $this->info('Cadangan dibuat: ' . $r['berkas'] . ' (' . number_format($r['ukuran'] / 1024, 1) . ' KB)');
        if ($r['salinan'] !== null) {
            $this->info('Salinan di perangkat kedua: ' . $r['salinan']);
            if ($r['lampiran_disalin'] !== null) {
                $this->info('Lampiran nota yang baru disalin: ' . $r['lampiran_disalin'] . ' berkas.');
            }
        } else {
            $this->warn('Folder salinan (SIMBA_CADANGAN_SALINAN) belum diatur: cadangan database dan lampiran nota hanya ada di satu perangkat.');
        }
        if ($r['dihapus'] !== []) {
            $this->line('Cadangan lama dihapus: ' . implode(', ', $r['dihapus']));
        }
        AuditService::catat('cadangan', 'sistem', null, null, ['berkas' => basename($r['berkas']), 'ukuran' => $r['ukuran'], 'salinan' => $r['salinan'] !== null]);

        return self::SUCCESS;
    }
}
