<?php

// Datos de comunidad para las pruebas e2e (se corre con `php artisan tinker` sobre la base de test).
use App\Models\Contact;
use App\Models\Restaurant;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopSchedule;
use App\Services\ModuleLicenseService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;

$r = Restaurant::query()->orderBy('id')->first();
$lic = app(ModuleLicenseService::class);
$s = $r->settings ?? [];
$s['licensed_modules'] = array_merge($lic->mapFor($r->id), ['contacts' => true, 'workshops' => true]);
$r->settings = $s;
$r->save();

$u = User::query()->create(['restaurant_id' => $r->id, 'name' => 'Pablo Profe', 'username' => 'profe', 'email' => 'profe@example.test',
    'password' => Hash::make('profe123'), 'role' => 'PROFESOR', 'is_active' => true]);

$docente = Contact::create(['restaurant_id' => $r->id, 'kind' => 'PROFESOR', 'name' => 'Laura Docente', 'phone' => '1122223333', 'is_active' => true]);
$alumno = Contact::create(['restaurant_id' => $r->id, 'kind' => 'ALUMNO', 'name' => 'Pedro Alumno', 'email' => 'pedro@example.test', 'is_active' => true]);
$w = Workshop::create(['restaurant_id' => $r->id, 'name' => 'Percusión', 'description' => 'Taller inicial', 'teacher_contact_id' => $docente->id,
    'room' => 'Sala 1', 'capacity' => 10, 'fee_cents' => 1500000, 'starts_on' => CarbonImmutable::now()->startOfMonth()->toDateString(),
    'ends_on' => CarbonImmutable::now()->addMonths(2)->toDateString(), 'status' => 'EN_CURSO']);
foreach ([1, 3] as $wd) {
    WorkshopSchedule::create(['workshop_id' => $w->id, 'weekday' => $wd, 'start_time' => '18:00', 'end_time' => '20:00']);
}
echo "seed ok user={$u->id} workshop={$w->id} alumno={$alumno->id}".PHP_EOL;
