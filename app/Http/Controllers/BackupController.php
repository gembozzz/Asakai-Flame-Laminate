<?php

namespace App\Http\Controllers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use ZipArchive;

class BackupController extends Controller
{
    private function folder(): string
    {
        return config('backup.backup.name');
    }

    private function backupPath(string $name): ?string
    {
        $filename = basename(str_replace('\\', '/', $name));

        if ($filename !== $name || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'zip') {
            return null;
        }

        return $this->folder() . '/' . $filename;
    }

    public function index()
    {
        $disk = Storage::disk('local');

        $backups = collect($disk->files($this->folder()))
            ->filter(fn($file) => str_ends_with($file, '.zip'))
            ->map(fn($file) => [
                'name' => basename($file),
                'size' => round($disk->size($file) / 1048576, 2),
                'date' => Carbon::createFromTimestamp($disk->lastModified($file), 'Asia/Jakarta'),
            ])
            ->sortByDesc('date')
            ->values();

        return view('backup.index', compact('backups'));
    }

    public function run()
    {
        $this->fixWindowsEnv();
        set_time_limit(0);

        if (Artisan::call('backup:run') !== 0) {
            return back()->with('error', 'Backup gagal dibuat. Cek storage/logs/laravel.log.');
        }

        return back()->with('status', 'Backup berhasil dibuat.');
    }

    public function destroy(string $name)
    {
        $path = $this->backupPath($name);

        if ($path === null) {
            return back()->with('error', 'File backup tidak valid.');
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            return back()->with('error', 'File backup tidak ditemukan.');
        }

        if (! $disk->delete($path)) {
            return back()->with('error', 'File backup gagal dihapus.');
        }

        return back()->with('status', 'File backup berhasil dihapus.');
    }

    public function restore(string $name)
    {
        $this->fixWindowsEnv();
        set_time_limit(0);

        $disk = Storage::disk('local');
        $path = $this->backupPath($name);

        if ($path === null || ! $disk->exists($path)) {
            return back()->with('error', 'File backup tidak ditemukan.');
        }

        // 1. Buka zip dan cari file .sql serta foto di dalamnya
        $zip = new ZipArchive();

        if ($zip->open($disk->path($path)) !== true) {
            return back()->with('error', 'File zip tidak bisa dibuka.');
        }

        if ($password = config('backup.backup.password')) {
            $zip->setPassword($password);
        }

        $sqlIndex = null;
        $photos = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = str_replace('\\', '/', $zip->getNameIndex($i));

            if (str_ends_with($entry, '/')) {
                continue;
            }

            if (str_contains($entry, 'db-dumps/') && str_ends_with($entry, '.sql')) {
                $sqlIndex = $i;
            } elseif (preg_match('#storage/app/public/(.+)$#', $entry, $match) && ! str_contains($match[1], '..')) {
                $photos[$i] = $match[1];
            }
        }

        if ($sqlIndex === null) {
            $zip->close();

            return back()->with('error', 'File database (.sql) tidak ditemukan di dalam zip.');
        }

        // 2. Pengaman: backup kondisi sekarang dulu, supaya restore bisa dibatalkan
        if (Artisan::call('backup:run') !== 0) {
            $zip->close();

            return back()->with('error', 'Backup pengaman gagal dibuat, restore dibatalkan.');
        }

        // 3. Keluarkan file .sql ke folder sementara
        $tmpDir = storage_path('app/restore-temp');
        File::ensureDirectoryExists($tmpDir);
        $sqlFile = $tmpDir . '/' . Str::random(10) . '.sql';

        $in = $zip->getStream($zip->getNameIndex($sqlIndex));
        $out = fopen($sqlFile, 'w');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        // 4. Import ke database memakai program mysql
        $db = config('database.connections.' . config('database.default'));

        $bin = rtrim($db['dump']['dump_binary_path'] ?? '', '/\\');
        $mysql = ($bin ? $bin . '/' : '') . (PHP_OS_FAMILY === 'Windows' ? 'mysql.exe' : 'mysql');

        $command = [$mysql, '-h', $db['host'], '-P', (string) $db['port'], '-u', $db['username']];

        if (! empty($db['password'])) {
            $command[] = '--password=' . $db['password'];
        }

        $command[] = $db['database'];

        $process = new Process($command);
        $process->setTimeout(600);
        $process->setInput(fopen($sqlFile, 'r'));
        $process->run();

        @unlink($sqlFile);

        if (! $process->isSuccessful()) {
            $zip->close();

            return back()->with('error', 'Restore database gagal: ' . $process->getErrorOutput());
        }

        // 5. Kembalikan foto ke storage/app/public
        $public = Storage::disk('public');

        foreach ($photos as $index => $relativePath) {
            $stream = $zip->getStream($zip->getNameIndex($index));
            $public->put($relativePath, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $zip->close();

        return back()->with('status', 'Restore berhasil. Database dan foto sudah dikembalikan.');
    }

    private function fixWindowsEnv(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return;
        }

        $root = getenv('SystemRoot') ?: 'C:\\Windows';

        putenv('SystemRoot=' . $root);
        $_ENV['SystemRoot'] = $root;
        $_SERVER['SystemRoot'] = $root;
    }
}
