<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seuls les catalogues de référence sont chargés. Aucune donnée métier fictive (règle du projet) :
 * établissements, comptes et dossiers sont créés par les parcours applicatifs.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleCatalogSeeder::class);
    }
}
