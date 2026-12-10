<?php

use App\Domaine\Socle\Jobs\BattementDeCoeur;
use App\Domaine\Socle\Sauvegardes\FrequenceSauvegarde;
use App\Domaine\Socle\Services\SurveillanceTaches;
use Illuminate\Support\Facades\Schedule;

/*
| Planificateur : `php artisan schedule:run` chaque minute
| (Planificateur de tâches sous Windows, cron sous Linux — guide d'installation).
*/

// S1-05 : battements de cœur. Le planificateur note son passage ; la petite tâche mise en
// file prouve que la file d'attente est traitée. Placés avant l'ouvrier ci-dessous, qui la
// traite dans la même minute. L'état du système alerte s'ils s'arrêtent.
Schedule::call(fn () => app(SurveillanceTaches::class)->battementPlanificateur())
    ->everyMinute()
    ->name('battement-planificateur');
Schedule::job(new BattementDeCoeur)
    ->everyMinute();

// Ouvrier de la file d'attente sans superviseur : il traite les tâches puis s'arrête.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3')
    ->everyMinute()
    ->withoutOverlapping();

// § 5.12 : une génération d'emploi du temps sans avancée depuis 5 minutes est relancée.
Schedule::command('talensys:edt-reprendre')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('talensys:sauvegarder')
    ->dailyAt('22:00')
    ->withoutOverlapping();
// Option « toutes les 6 heures » (§8), réglée sur l'écran Sauvegardes : 4 h, 10 h et 16 h en plus.
Schedule::command('talensys:sauvegarder')
    ->cron('0 '.implode(',', FrequenceSauvegarde::HEURES_SUPPLEMENTAIRES).' * * *')
    ->when(fn () => app(FrequenceSauvegarde::class)->toutesLesSixHeures())
    ->withoutOverlapping();

// VIE-05 : récapitulatif quotidien des absences aux parents, à l'heure fixée par chaque établissement.
Schedule::command('talensys:absences-recapitulatif')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// S2-11 : accès au portail des familles non réinscrites, fermé après la date limite de réinscription.
Schedule::command('talensys:portail-non-reinscrits')
    ->dailyAt('06:00')
    ->withoutOverlapping();

Schedule::command('talensys:mots-parents-non-lus')
    ->dailyAt('08:00')
    ->withoutOverlapping();

// CA-SOC-02 : les e-mails abandonnés pendant une coupure d'internet repartent d'eux-mêmes.
Schedule::command('talensys:relancer-emails')
    ->hourly()
    ->withoutOverlapping();
// §8 : anonymisation des anciens élèves (désactivée tant que le délai vaut 0).
Schedule::command('talensys:anonymiser-anciens')
    ->monthlyOn(1, '03:00')
    ->withoutOverlapping();
// GES-06 : alerte 30 jours avant la fin d'un contrat du personnel.
Schedule::command('talensys:contrats-echeance')
    ->dailyAt('07:30')
    ->withoutOverlapping();
