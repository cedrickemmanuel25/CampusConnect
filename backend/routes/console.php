<?php

use App\Domain\Audit\Audit;
use App\Domain\Notifications\OutboxProcessor;
use App\Models\CentralAssignment;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * F-NTF-01 — Diffusion de l'outbox (notifications internes puis canaux externes). Lancer en
 * continu en développement (start-backend.ps1) : php artisan campus:outbox --loop
 */
Artisan::command('campus:outbox {--loop : Traiter en continu} {--sleep=2 : Pause entre deux passes (s)}', function () {
    do {
        $result = OutboxProcessor::run();
        if ($result['processed'] + $result['failed'] > 0) {
            $this->info("Outbox : {$result['processed']} traité(s), {$result['failed']} en échec.");
        }
        if ($this->option('loop')) {
            sleep(max(1, (int) $this->option('sleep')));
        }
    } while ($this->option('loop'));
})->purpose('Diffuser les événements de l\'outbox en notifications');

Schedule::command('campus:outbox')->everyMinute()->withoutOverlapping();

/*
 * Amorçage technique des premiers comptes centraux (aucune donnée fictive : identité réelle saisie
 * par l'exploitant). Autorisé uniquement pour un rôle sensible que personne ne détient encore
 * (sécurité, approbateur, administrateur central) ; toute délégation ultérieure passe par
 * F-CEN-07 (demande → approbation distincte → attribution). Action tracée dans audit_logs.
 *   php artisan campus:bootstrap-central prenom.nom@domaine central_security --first-name=… --last-name=…
 */
Artisan::command('campus:bootstrap-central {email} {role} {--first-name=} {--last-name=}', function () {
    $bootstrapRoles = ['central_security', 'central_approver', 'central_admin'];
    $roleCode = (string) $this->argument('role');
    if (! in_array($roleCode, $bootstrapRoles, true)) {
        $this->error('Rôles amorçables : '.implode(', ', $bootstrapRoles).'. Les autres rôles passent par F-CEN-07.');

        return 1;
    }
    $role = Role::query()->where('code', $roleCode)->where('scope', 'central')->first();
    if ($role === null) {
        $this->error('Catalogue des rôles absent : lancer php artisan db:seed.');

        return 1;
    }
    if (CentralAssignment::query()->where('role_id', $role->id)->exists()) {
        $this->error("Le rôle {$roleCode} est déjà attribué : utiliser la délégation F-CEN-07.");

        return 1;
    }
    $email = mb_strtolower(trim((string) $this->argument('email')));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Adresse e-mail invalide.');

        return 1;
    }
    $user = User::query()->where('email', $email)->first();
    if ($user === null) {
        $first = trim((string) $this->option('first-name'));
        $last = trim((string) $this->option('last-name'));
        if ($first === '' || $last === '') {
            $this->error('Compte inexistant : --first-name et --last-name sont requis pour le créer.');

            return 1;
        }
        $password = (string) $this->secret('Mot de passe (12 caractères minimum)');
        if (mb_strlen($password) < 12 || $password !== (string) $this->secret('Confirmation')) {
            $this->error('Mot de passe trop court ou confirmation différente.');

            return 1;
        }
        $user = User::query()->create(['email' => $email, 'password_hash' => $password, 'first_name' => $first,
            'last_name' => $last, 'status' => User::STATUS_ACTIVE]);
    }
    $assignment = CentralAssignment::query()->create(['user_id' => $user->id, 'role_id' => $role->id]);
    Audit::record('central_role.bootstrapped', 'central_assignment', $assignment->id,
        ['user_id' => $user->id, 'role' => $roleCode], 'Amorçage technique en console', actorId: $user->id);
    $this->info("Rôle {$roleCode} attribué à {$email}.");

    return 0;
})->purpose('Amorcer un rôle central sensible encore vacant (puis délégation F-CEN-07)');
