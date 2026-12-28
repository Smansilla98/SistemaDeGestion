<?php

// Datos de comunidad para las pruebas e2e (se corre con `php artisan tinker` sobre la base de test).
use App\Models\Contact;
use App\Models\RadioHour;
use App\Models\RadioNotification;
use App\Models\RadioOperator;
use App\Models\RadioOperatorAvailability;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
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
$s['licensed_modules'] = array_merge($lic->mapFor($r->id), ['radio' => true, 'contacts' => true, 'workshops' => true]);
$r->settings = $s;
$r->save();

$u = User::query()->create(['restaurant_id' => $r->id, 'name' => 'Ana Radio', 'username' => 'radio', 'email' => 'radio@example.test',
    'password' => Hash::make('radio123'), 'role' => 'OPERADOR_RADIO', 'is_active' => true]);
$ana = RadioOperator::create(['restaurant_id' => $r->id, 'user_id' => $u->id, 'name' => 'Ana', 'phone' => '11 5555-4444', 'is_active' => true, 'hourly_rate' => 3000]);
$luis = RadioOperator::create(['restaurant_id' => $r->id, 'name' => 'Luis', 'phone' => '11 6666-7777', 'is_active' => true]);
RadioOperatorAvailability::create(['radio_operator_id' => $ana->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '12:00']);
$p = RadioProgram::create(['restaurant_id' => $r->id, 'name' => 'Vinilos del sur', 'host' => 'Marta', 'duration_minutes' => 60,
    'operators_needed' => 2, 'requires_studio' => false, 'is_active' => true]);
$p->operators()->sync([$ana->id, $luis->id]);
$t = CarbonImmutable::now()->addDay()->setTime(18, 0);
$slot = RadioSlot::create(['restaurant_id' => $r->id, 'radio_program_id' => $p->id, 'starts_at' => $t, 'ends_at' => $t->addHour(),
    'requires_studio' => false, 'status' => RadioSlot::PROGRAMADO]);
$slot->operators()->sync([$ana->id, $luis->id]);
RadioNotification::create(['restaurant_id' => $r->id, 'radio_slot_id' => $slot->id, 'radio_operator_id' => $ana->id, 'user_id' => $u->id,
    'trigger' => 'ASIGNACION', 'channel' => 'app', 'title' => 'Te asignaron una emisión', 'message' => 'Vinilos del sur, mañana 18:00',
    'status' => RadioNotification::ENVIADA, 'dedupe_key' => 'e2e-1']);
RadioHour::create(['restaurant_id' => $r->id, 'radio_operator_id' => $ana->id, 'radio_program_id' => $p->id, 'date' => CarbonImmutable::now()->startOfMonth()->toDateString(),
    'starts_at' => '18:00', 'ends_at' => '19:00', 'minutes' => 60, 'task' => 'VIDEO', 'rate' => 3000, 'amount' => 3000, 'from_grid' => false]);

$docente = Contact::create(['restaurant_id' => $r->id, 'kind' => 'PROFESOR', 'name' => 'Laura Docente', 'phone' => '1122223333', 'is_active' => true]);
$alumno = Contact::create(['restaurant_id' => $r->id, 'kind' => 'ALUMNO', 'name' => 'Pedro Alumno', 'email' => 'pedro@example.test', 'is_active' => true]);
$w = Workshop::create(['restaurant_id' => $r->id, 'name' => 'Percusión', 'description' => 'Taller inicial', 'teacher_contact_id' => $docente->id,
    'room' => 'Sala 1', 'capacity' => 10, 'fee_cents' => 1500000, 'starts_on' => CarbonImmutable::now()->startOfMonth()->toDateString(),
    'ends_on' => CarbonImmutable::now()->addMonths(2)->toDateString(), 'status' => 'EN_CURSO']);
foreach ([1, 3] as $wd) {
    WorkshopSchedule::create(['workshop_id' => $w->id, 'weekday' => $wd, 'start_time' => '18:00', 'end_time' => '20:00']);
}
echo "seed ok user={$u->id} workshop={$w->id} alumno={$alumno->id}".PHP_EOL;
