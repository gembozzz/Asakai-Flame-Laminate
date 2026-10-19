<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class VersionController extends Controller
{
    public function index()
    {
        $viewData = [
            'version' => config('version'),
        ];

        if (auth()->user()->hasRole('Admin')) {
            $driver = (string) config(
                'database.connections.'.config('database.default').'.driver',
                'Tidak tersedia'
            );
            $driverName = match ($driver) {
                'mysql' => 'MySQL',
                'mariadb' => 'MariaDB',
                'pgsql' => 'PostgreSQL',
                'sqlite' => 'SQLite',
                default => ucfirst($driver),
            };
            $databaseVersion = 'Tidak tersedia';

            try {
                $databaseVersion = DB::selectOne('select version() as version')?->version
                    ?: 'Tidak tersedia';
            } catch (Throwable $exception) {
                Log::warning('Database version is unavailable on the Version page.', [
                    'exception' => $exception::class,
                ]);
            }

            $viewData['systemInfo'] = [
                'laravel' => app()->version(),
                'php' => PHP_VERSION,
                'database' => trim($driverName.' '.$databaseVersion),
                'environment' => config('app.env'),
                'timezone' => config('app.timezone'),
            ];
        }

        return view('settings.version', $viewData);
    }
}
