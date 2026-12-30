<?php

namespace App\Platform\Backups;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Cópia dos backups fora do servidor (S3, Backblaze B2, Cloudflare R2, Wasabi...).
 * Liga com BACKUPS_OFFSITE_DISK=s3 e as variáveis AWS_*; desligado, nada muda.
 * Os caminhos no bucket são os mesmos do disco local "backups".
 */
class Offsite
{
    private const NOTE = 'database-offsite.json';

    public function enabled(): bool
    {
        return (string) config('platform.backups.offsite_disk') !== '';
    }

    public function disk(): Filesystem
    {
        return Storage::disk(config('platform.backups.offsite_disk'));
    }

    /**
     * Envia uma pasta (ou um arquivo) do disco local para o bucket e confere o tamanho lá.
     * Termina sem erro só se tudo chegou.
     */
    public function upload(string $path): void
    {
        $local = Storage::disk('backups');
        $files = $local->directoryExists($path) ? $local->allFiles($path) : [$path];

        foreach ($files as $file) {
            $stream = $local->readStream($file);

            try {
                $sent = $this->disk()->writeStream($file, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            // Disco com "throw" desligado não lança erro: devolve false.
            if ($sent === false || $this->disk()->size($file) !== $local->size($file)) {
                throw new RuntimeException("A cópia de {$file} não chegou inteira ao armazenamento externo.");
            }
        }
    }

    /** Último backup do banco inteiro que chegou ao bucket (fica anotado no disco local). */
    public function lastDatabaseCopy(): ?string
    {
        return $this->notes()->exists(self::NOTE)
            ? json_decode((string) $this->notes()->get(self::NOTE), true)['file'] ?? null
            : null;
    }

    public function noteDatabaseCopy(string $file): void
    {
        $this->notes()->put(self::NOTE, json_encode(['file' => $file, 'at' => now()->toIso8601String()]));
    }

    private function notes(): Filesystem
    {
        return Storage::disk('backups');
    }

    public function delete(string $path): void
    {
        $this->disk()->directoryExists($path) ? $this->disk()->deleteDirectory($path) : $this->disk()->delete($path);
    }

    /** Traz do bucket o que não está mais no servidor (ex.: restaurar num servidor novo). */
    public function download(string $path): bool
    {
        $files = $this->disk()->allFiles($path);

        foreach ($files as $file) {
            $stream = $this->disk()->readStream($file);
            Storage::disk('backups')->writeStream($file, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return $files !== [];
    }
}
