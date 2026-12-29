<?php

use App\Models\Contact;
use App\Models\OrganizationMembership;
use App\Models\Workshop;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org);
    $this->actingAs($this->admin);
});

function wsTeacherOptions($test): array
{
    return $test->get(route('workshops.create'))->assertOk()->viewData('teachers')->pluck('label', 'value')->all();
}

it('ofrece profes, artistas y cuentas de profe, pero no alumnos', function () {
    $profe = Contact::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Marta Ríos', 'kind' => 'PROFESOR']);
    Contact::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Federico Avalos', 'kind' => 'ALUMNO']);
    $cuenta = orgUser($this->org, 'PROFESOR', ['name' => 'Lucía Paz', 'email' => 'lucia@example.com']);

    $opts = wsTeacherOptions($this);

    expect($opts)->toHaveKey('c:'.$profe->id)
        ->toHaveKey('u:'.$cuenta->id)
        ->not->toContain('Federico Avalos');
});

it('no repite a una persona que tiene cuenta y ficha de contacto', function () {
    $cuenta = orgUser($this->org, 'PROFESOR', ['name' => 'Lucía Paz', 'email' => 'lucia@example.com']);
    $ficha = Contact::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Lucía Paz', 'kind' => 'PROFESOR', 'email' => 'lucia@example.com']);

    $opts = wsTeacherOptions($this);

    expect(array_keys($opts, 'Lucía Paz'))->toBe(['c:'.$ficha->id]);
    expect($opts)->not->toHaveKey('u:'.$cuenta->id);
});

it('al elegir una cuenta sin ficha, le crea la ficha ligada y el profe ve su taller', function () {
    $cuenta = orgUser($this->org, 'PROFESOR', ['name' => 'Lucía Paz', 'email' => 'lucia@example.com']);

    $this->post(route('workshops.store'), ['name' => 'Cerámica', 'status' => 'ABIERTO', 'teacher' => 'u:'.$cuenta->id])
        ->assertSessionHasNoErrors();

    $ws = Workshop::query()->where('name', 'Cerámica')->firstOrFail();
    expect($ws->teacher->user_id)->toBe($cuenta->id)
        ->and($ws->teacher->kind)->toBe('PROFESOR')
        ->and($ws->isTaughtBy($cuenta))->toBeTrue();

    // Una segunda vez no crea otra ficha.
    $this->post(route('workshops.store'), ['name' => 'Cerámica II', 'status' => 'ABIERTO', 'teacher' => 'u:'.$cuenta->id]);
    expect(Contact::query()->where('user_id', $cuenta->id)->count())->toBe(1);
});

it('una cuenta sumada por membresía también puede quedar como profe', function () {
    $otraOrg = communityOrg();
    $cuenta = orgUser($otraOrg, 'PROFESOR', ['name' => 'Invitado']);
    OrganizationMembership::query()->create(['user_id' => $cuenta->id, 'restaurant_id' => $this->org->id, 'role' => 'ARTISTA', 'is_active' => true]);

    expect(wsTeacherOptions($this))->toHaveKey('u:'.$cuenta->id);

    $this->post(route('workshops.store'), ['name' => 'Clown', 'status' => 'ABIERTO', 'teacher' => 'u:'.$cuenta->id])->assertSessionHasNoErrors();
    expect(Workshop::query()->where('name', 'Clown')->first()->teacher->kind)->toBe('ARTISTA');
});

it('crea el profe nuevo desde el formulario y reutiliza uno existente por email', function () {
    $this->post(route('workshops.store'), ['name' => 'Teatro', 'status' => 'ABIERTO', 'teacher' => 'new',
        'new_teacher_name' => 'Sol Díaz', 'new_teacher_email' => 'sol@example.com', 'new_teacher_phone' => '11 4444 0000'])
        ->assertSessionHasNoErrors();

    $teatro = Workshop::query()->where('name', 'Teatro')->firstOrFail();
    expect($teatro->teacher->name)->toBe('Sol Díaz')->and($teatro->teacher->kind)->toBe('PROFESOR');

    $this->post(route('workshops.store'), ['name' => 'Teatro II', 'status' => 'ABIERTO', 'teacher' => 'new',
        'new_teacher_name' => 'Sol Diaz', 'new_teacher_email' => 'SOL@example.com']);

    expect(Workshop::query()->where('name', 'Teatro II')->value('teacher_contact_id'))->toBe($teatro->teacher_contact_id)
        ->and(Contact::query()->where('email', 'sol@example.com')->count())->toBe(1);
});

it('pide el nombre del profe nuevo y rechaza ids de otra organización', function () {
    $this->post(route('workshops.store'), ['name' => 'X', 'status' => 'ABIERTO', 'teacher' => 'new'])
        ->assertSessionHasErrors('new_teacher_name');

    $ajeno = Contact::query()->create(['restaurant_id' => communityOrg()->id, 'name' => 'Ajeno', 'kind' => 'PROFESOR']);
    $this->post(route('workshops.store'), ['name' => 'Y', 'status' => 'ABIERTO', 'teacher' => 'c:'.$ajeno->id])
        ->assertSessionHasErrors('teacher');
    expect(Workshop::query()->where('name', 'Y')->exists())->toBeFalse();
});

it('al editar mantiene al profe actual aunque sea de otro tipo', function () {
    $alumna = Contact::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Ana Alumna', 'kind' => 'ALUMNO']);
    $ws = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Murga', 'status' => 'ABIERTO', 'teacher_contact_id' => $alumna->id]);

    $this->get(route('workshops.edit', $ws))->assertOk()->assertSee('value="c:'.$alumna->id.'" selected', false);
});

it('inscribir a una persona nueva que ya existe no duplica el contacto', function () {
    $ws = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Murga', 'status' => 'ABIERTO']);
    $ana = Contact::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Ana Pérez', 'kind' => 'ALUMNO', 'phone' => '11 5555 0001']);

    $this->post(route('workshops.enroll', $ws), ['new_name' => 'Ana Perez', 'new_phone' => '11 5555 0001'])->assertSessionHasNoErrors();

    expect(Contact::query()->where('phone', '11 5555 0001')->count())->toBe(1)
        ->and($ws->enrollments()->value('contact_id'))->toBe($ana->id);
});
