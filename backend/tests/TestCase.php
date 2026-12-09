<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;

abstract class TestCase extends BaseTestCase
{
    private static bool $schemaChecked = false;

    /**
     * Base campus_connect_test : migrée une seule fois, puis uniquement quand le contenu des
     * migrations change (empreinte conservée dans storage/framework/testing). Chaque test qui
     * utilise DatabaseTransactions s'exécute dans une transaction annulée à la fin.
     */
    protected function setUpTraits()
    {
        // Avant l'ouverture de la transaction du test : le DDL MySQL valide implicitement toute transaction.
        $this->ensureSchema();

        return parent::setUpTraits();
    }

    private function ensureSchema(): void
    {
        if (! self::$schemaChecked && in_array(DatabaseTransactions::class, class_uses_recursive(static::class), true)) {
            $files = glob(database_path('migrations/*.php'));
            sort($files);
            $hash = hash('sha256', implode('|', array_map(fn ($f) => basename($f).':'.hash_file('sha256', $f), $files)));
            $marker = storage_path('framework/testing/schema.hash');
            if (! is_file($marker) || trim((string) file_get_contents($marker)) !== $hash) {
                Artisan::call('migrate:fresh', ['--force' => true]);
                @mkdir(dirname($marker), 0777, true);
                file_put_contents($marker, $hash);
            }
            self::$schemaChecked = true;
        }
    }
}
