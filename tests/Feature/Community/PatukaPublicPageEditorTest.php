<?php

use App\Models\Workshop;
use App\Support\PublicPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->org = communityOrg();
    $this->admin = orgUser($this->org);
    Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Percusión', 'status' => 'ABIERTO']);
});

function page(): array
{
    return PublicPage::load(test()->org->fresh());
}

function sectionOf(string $type): array
{
    return collect(page()['sections'])->firstWhere('type', $type);
}

it('sin editar, la portada es la de siempre (portada, talleres, agenda, el espacio y contacto)', function () {
    $this->get('/')->assertOk()
        ->assertSeeInOrder(['Ver talleres', 'Inscripción abierta', 'Percusión', 'Próximas fechas', 'Mucho más que talleres', 'Contacto'])
        ->assertSee('Equipo');
});

it('solo administración y gerencia entran al editor', function () {
    $this->actingAs(orgUser($this->org, 'MOZO'))->get(route('configuration.public-page.edit'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('configuration.public-page.edit'))->assertOk()->assertSee('Página principal');
    $this->actingAs(orgUser($this->org, 'GERENTE'))->get(route('configuration.public-page.preview'))->assertOk()->assertSee('Percusión');
});

it('edita el encabezado, el contenido y el pie', function () {
    $this->actingAs($this->admin);
    $hero = sectionOf('hero');

    $this->put(route('configuration.public-page.update', $hero['id']), [
        'show_logo' => '0', 'title' => 'Bienvenides a casa', 'text' => 'Un lugar **para todes**',
        'button1_label' => 'Escribinos', 'button1_url' => 'wa.me/5491100000000', 'button2_label' => '', 'button2_url' => '',
        'anchor' => 'Inicio Patuka', 'background' => 'claro',
    ])->assertSessionHasNoErrors();

    $this->put(route('configuration.public-page.update', 'header'), [
        'show_logo' => '1', 'brand_text' => '', 'show_team' => '0', 'team_label' => '',
        'links' => [['label' => 'Talleres', 'url' => '#talleres'], ['label' => '', 'url' => ''], ['label' => 'Blog', 'url' => 'https://blog.example.com']],
    ])->assertSessionHasNoErrors();

    $this->put(route('configuration.public-page.update', 'footer'), [
        'show_logo' => '1', 'text' => 'Hecho con amor', 'show_social' => '1', 'links' => [], 'copyright' => 'Patuka {año}',
    ])->assertSessionHasNoErrors();

    $p = page();
    expect($p['header']['links'])->toHaveCount(2)
        ->and($p['header']['show_team'])->toBeFalse()
        ->and(sectionOf('hero')['data']['anchor'])->toBe('inicio-patuka')
        ->and(sectionOf('hero')['data']['button1_url'])->toBe('https://wa.me/5491100000000');

    auth()->logout();
    $this->get('/')->assertOk()
        ->assertSee('Bienvenides a casa')->assertSee('<strong>para todes</strong>', false)
        ->assertSee('id="inicio-patuka"', false)->assertSee('class="hero bg-claro', false)
        ->assertSee('Blog')->assertDontSee('bi-person"></i> Equipo', false)
        ->assertSee('Hecho con amor')->assertSee('Patuka '.date('Y'));
});

it('rechaza enlaces peligrosos y no deja HTML propio', function () {
    $this->actingAs($this->admin);
    $hero = sectionOf('hero');

    $this->put(route('configuration.public-page.update', $hero['id']), [
        'show_logo' => '1', 'title' => '', 'text' => '', 'button1_label' => 'X', 'button1_url' => 'javascript:alert(1)',
    ])->assertSessionHasErrors('button1_url');

    $text = collect(page()['sections'])->count();
    $this->post(route('configuration.public-page.store'), ['type' => 'text'])->assertRedirect();
    $new = collect(page()['sections'])->last();
    expect(count(page()['sections']))->toBe($text + 1)->and($new['type'])->toBe('text');

    $this->put(route('configuration.public-page.update', $new['id']), [
        'title' => 'Hola', 'body' => '<script>alert(1)</script> [link](javascript:alert(1))', 'align' => 'center', 'background' => 'oscuro',
    ])->assertSessionHasNoErrors();

    auth()->logout();
    $this->get('/')->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('href="javascript:', false);
});

it('agrega, mueve, oculta, duplica y elimina secciones', function () {
    $this->actingAs($this->admin);
    $first = page()['sections'][0]['id'];

    $this->post(route('configuration.public-page.store'), ['type' => 'cta', 'after' => '__start']);
    expect(page()['sections'][0]['type'])->toBe('cta');

    $cta = page()['sections'][0]['id'];
    $this->post(route('configuration.public-page.move', $cta), ['dir' => 'down']);
    expect(page()['sections'][1]['id'])->toBe($cta)->and(page()['sections'][0]['id'])->toBe($first);

    $agenda = sectionOf('agenda')['id'];
    $this->post(route('configuration.public-page.toggle', $agenda));
    expect(sectionOf('agenda')['visible'])->toBeFalse();
    auth()->logout();
    $this->get('/')->assertDontSee('Estamos armando la agenda');
    $this->actingAs($this->admin);

    $count = count(page()['sections']);
    $this->post(route('configuration.public-page.duplicate', $cta));
    expect(count(page()['sections']))->toBe($count + 1);

    $this->delete(route('configuration.public-page.destroy', $cta));
    expect(collect(page()['sections'])->pluck('id'))->not->toContain($cta)
        ->and(count(page()['sections']))->toBe($count);
});

it('sube fotos achicadas y borra las que se reemplazan o quitan', function () {
    $this->actingAs($this->admin);
    $this->post(route('configuration.public-page.store'), ['type' => 'image_text']);
    $sec = sectionOf('image_text');

    $base = ['title' => 'Sala', 'body' => 'La sala grande', 'image_side' => 'right', 'background' => 'oscuro'];
    $this->put(route('configuration.public-page.update', $sec['id']), $base + ['image' => UploadedFile::fake()->image('sala.jpg', 3000, 2000)])
        ->assertSessionHasNoErrors();
    $path = sectionOf('image_text')['data']['image'];
    Storage::disk('public')->assertExists($path);
    expect(getimagesizefromstring(Storage::disk('public')->get($path))[0])->toBe(2000);

    $this->put(route('configuration.public-page.update', $sec['id']), $base + ['image' => UploadedFile::fake()->image('otra.png', 400, 300)]);
    $newPath = sectionOf('image_text')['data']['image'];
    Storage::disk('public')->assertMissing($path);
    Storage::disk('public')->assertExists($newPath);

    $this->put(route('configuration.public-page.update', $sec['id']), $base + ['image_remove' => '1']);
    expect(sectionOf('image_text')['data']['image'])->toBeNull();
    Storage::disk('public')->assertMissing($newPath);

    // Galería: agrega varias y quita las destildadas.
    $this->post(route('configuration.public-page.store'), ['type' => 'gallery']);
    $g = sectionOf('gallery');
    $this->put(route('configuration.public-page.update', $g['id']), ['title' => 'Fotos', 'images' => [
        UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg'),
    ]]);
    $imgs = sectionOf('gallery')['data']['images'];
    expect($imgs)->toHaveCount(2);
    $this->put(route('configuration.public-page.update', $g['id']), ['title' => 'Fotos', 'images_keep' => [$imgs[1]]]);
    expect(sectionOf('gallery')['data']['images'])->toBe([$imgs[1]]);
    Storage::disk('public')->assertMissing($imgs[0]);
});

it('el video acepta YouTube y Vimeo', function () {
    expect(PublicPage::embedUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3'))->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
        ->and(PublicPage::embedUrl('https://youtu.be/dQw4w9WgXcQ'))->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
        ->and(PublicPage::embedUrl('https://vimeo.com/76979871'))->toBe('https://player.vimeo.com/video/76979871')
        ->and(PublicPage::embedUrl('https://example.com/x'))->toBeNull();
});

it('vuelve al diseño original', function () {
    $this->actingAs($this->admin);
    $this->post(route('configuration.public-page.store'), ['type' => 'gallery']);
    $this->post(route('configuration.public-page.reset'));

    expect(collect(page()['sections'])->pluck('type')->all())->toBe(['hero', 'workshops', 'nodo', 'agenda', 'features', 'contact']);
});

it('otra organización no ve ni toca la página ajena', function () {
    $other = communityOrg();
    $otherAdmin = orgUser($other);
    $id = page()['sections'][0]['id'];

    // Cada quien edita la página de su organización: la ajena queda igual.
    $this->actingAs($otherAdmin)->post(route('configuration.public-page.toggle', $id))->assertRedirect();
    expect(page()['sections'][0]['visible'])->toBeTrue()
        ->and(PublicPage::load($other->fresh())['sections'][0]['visible'])->toBeFalse();

    $this->actingAs($otherAdmin)->post(route('configuration.public-page.toggle', 'noexiste'))->assertNotFound();
});

it('los datos de contacto se editan desde la sección Contacto', function () {
    $this->actingAs($this->admin);
    $this->get(route('configuration.public-page.edit'))->assertOk()->assertSee('name="contact[whatsapp]"', false);

    $base = ['kicker' => 'Contacto', 'title' => 'Vení', 'anchor' => 'contacto', 'background' => 'negro', 'empty' => 'Pronto, datos'];
    $this->put(route('configuration.public-page.update', 'contacto'), $base + ['contact' => ['email' => 'no-es-mail']])
        ->assertSessionHasErrors('contact.email');

    $this->put(route('configuration.public-page.update', 'contacto'), $base + ['contact' => [
        'address' => 'Calle Falsa 123', 'hours' => 'Mar a dom 17 a 23 h', 'whatsapp' => '+54 9 11 2233-4455',
        'instagram' => '@patuka.ec', 'phone' => '', 'email' => 'hola@patuka.test',
    ]])->assertSessionHasNoErrors();

    $org = $this->org->fresh();
    expect($org->address)->toBe('Calle Falsa 123')
        ->and($org->settings['public']['instagram'])->toBe('@patuka.ec');

    auth()->logout();
    $this->get('/')->assertSee('Calle Falsa 123')->assertSee('https://wa.me/5491122334455', false)
        ->assertSee('hola@patuka.test')->assertDontSee('Pronto, datos');
});
