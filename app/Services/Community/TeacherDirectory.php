<?php

declare(strict_types=1);

namespace App\Services\Community;

use App\Models\Contact;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Quién puede quedar como profe / responsable de un taller.
 *
 * No son todos los contactos (los alumnos no van): son los profes y artistas de Contactos,
 * quienes ya dan algún taller y las cuentas con rol Profesor o Artista, aunque todavía no
 * tengan ficha de contacto. Cada persona aparece una sola vez: una cuenta que ya tiene
 * ficha (por user_id o por email) se muestra como esa ficha.
 *
 * Los valores del selector son "c:{contact_id}" o "u:{user_id}". Al guardar, una cuenta sin
 * ficha recibe una ficha ligada (así ve sus talleres y toma asistencia).
 */
final class TeacherDirectory
{
    public const ROLES = [User::ROLE_PROFESOR, User::ROLE_ARTISTA];

    private const KIND_BY_ROLE = [User::ROLE_PROFESOR => 'PROFESOR', User::ROLE_ARTISTA => 'ARTISTA'];

    public function __construct(private readonly ContactService $contacts) {}

    /**
     * @return Collection<int, array{value: string, label: string, hint: string}>
     */
    public function options(int $restaurantId, ?int $currentContactId = null): Collection
    {
        $users = $this->teacherUsers($restaurantId);
        $teachingIds = Workshop::query()->where('restaurant_id', $restaurantId)->whereNotNull('teacher_contact_id')
            ->distinct()->pluck('teacher_contact_id');

        $contacts = Contact::query()->where('restaurant_id', $restaurantId)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('is_active', true)->where(fn ($k) => $k
                ->whereIn('kind', array_values(self::KIND_BY_ROLE))
                ->orWhereIn('id', $teachingIds)
                ->orWhereIn('user_id', $users->keys())))
                ->when($currentContactId, fn ($w) => $w->orWhere('id', $currentContactId)))
            ->orderBy('name')->get(['id', 'name', 'alias', 'kind', 'email', 'phone', 'user_id']);

        $seenUsers = [];
        $seenEmails = [];
        /** @var Collection<int, array{value: string, label: string, email: string, phone: string, hint: string}> $out */
        $out = collect();
        foreach ($contacts as $c) {
            $email = Str::lower((string) $c->email);
            if (($c->user_id && isset($seenUsers[$c->user_id])) || ($email !== '' && isset($seenEmails[$email]))) {
                continue;
            }
            if ($c->user_id) {
                $seenUsers[$c->user_id] = true;
            }
            if ($email !== '') {
                $seenEmails[$email] = true;
            }
            $out->push(['value' => 'c:'.$c->id, 'label' => (string) $c->name, 'email' => $email, 'phone' => (string) $c->phone,
                'hint' => $c->kindLabel().($c->user_id ? ' · con cuenta' : '')]);
        }
        foreach ($users as $u) {
            $email = Str::lower((string) $u->email);
            if (isset($seenUsers[$u->id]) || ($email !== '' && isset($seenEmails[$email]))) {
                continue;
            }
            $out->push(['value' => 'u:'.$u->id, 'label' => (string) $u->name, 'email' => $email, 'phone' => '',
                'hint' => (User::roleLabels()[$u->getAttribute('teacher_role')] ?? 'Profesor').' · con cuenta']);
        }

        // Mismo nombre, personas distintas: se agrega el email o teléfono para distinguirlas.
        $names = $out->countBy(fn ($o) => Str::lower(Str::ascii(trim($o['label']))));

        return $out->sortBy(fn ($o) => Str::lower(Str::ascii($o['label'])))->values()
            ->map(function ($o) use ($names) {
                $dup = ($names[Str::lower(Str::ascii(trim($o['label'])))] ?? 0) > 1;
                $extra = $dup ? ($o['email'] ?: $o['phone']) : '';

                return ['value' => $o['value'], 'label' => $o['label'], 'hint' => $o['hint'].($extra !== '' ? ' · '.$extra : '')];
            });
    }

    /**
     * Pasa la elección del formulario a un contact_id. "u:{id}" liga (o crea) la ficha de esa cuenta.
     */
    public function resolve(int $restaurantId, string $value): ?int
    {
        if ($value === '') {
            return null;
        }
        if (preg_match('/^c:(\d+)$/', $value, $m)) {
            $contact = Contact::query()->where('restaurant_id', $restaurantId)->find((int) $m[1]);

            if ($contact === null) {
                throw ValidationException::withMessages(['teacher' => 'Ese profe no es de esta organización.']);
            }

            return $contact->id;
        }
        if (preg_match('/^u:(\d+)$/', $value, $m)) {
            $user = $this->teacherUsers($restaurantId)->get((int) $m[1])
                ?? throw ValidationException::withMessages(['teacher' => 'Esa cuenta no es de un profe de esta organización.']);

            return $this->contactForUser($restaurantId, $user)->id;
        }

        throw ValidationException::withMessages(['teacher' => 'Elegí un profe de la lista.']);
    }

    /** Profe nuevo cargado desde el formulario del taller: si ya existe (email o teléfono), se reutiliza. */
    public function createNew(int $restaurantId, string $name, ?string $email, ?string $phone): Contact
    {
        $contact = $this->contacts->findOrCreate($restaurantId, $name, $email, $phone, 'PROFESOR');
        // Un contacto genérico (público, participante, cliente) pasa a ser profe; alumno, artista
        // o emprendedor conservan su tipo (pueden ser las dos cosas).
        if (in_array($contact->kind, ['PUBLICO', 'PARTICIPANTE', 'CLIENTE'], true)) {
            $contact->update(['kind' => 'PROFESOR']);
        }

        return $contact;
    }

    private function contactForUser(int $restaurantId, User $user): Contact
    {
        $contact = Contact::query()->where('restaurant_id', $restaurantId)->where('user_id', $user->id)->first()
            ?? (filled($user->email) ? Contact::query()->where('restaurant_id', $restaurantId)->whereNull('user_id')
                ->where('email', Str::lower((string) $user->email))->first() : null);
        if ($contact) {
            if ($contact->user_id === null) {
                $contact->forceFill(['user_id' => $user->id])->save();
            }

            return $contact;
        }

        return Contact::query()->create([
            'restaurant_id' => $restaurantId, 'user_id' => $user->id, 'name' => $user->name,
            'email' => filter_var($user->email, FILTER_VALIDATE_EMAIL) && $user->email !== 'email@email.com' ? Str::lower($user->email) : null,
            'kind' => self::KIND_BY_ROLE[$user->getAttribute('teacher_role')] ?? 'PROFESOR',
        ]);
    }

    /**
     * Cuentas activas con rol de profe o artista en la organización (propias o sumadas por membresía).
     *
     * @return Collection<int, User> por id
     */
    private function teacherUsers(int $restaurantId): Collection
    {
        $own = User::query()->where('restaurant_id', $restaurantId)->where('is_active', true)
            ->whereIn('role', self::ROLES)->get(['id', 'name', 'email', 'role'])
            ->each(fn (User $u) => $u->setAttribute('teacher_role', $u->role));

        $members = OrganizationMembership::query()->where('restaurant_id', $restaurantId)->where('is_active', true)
            ->whereIn('role', self::ROLES)->get(['user_id', 'role']);
        $extra = $members->isEmpty() ? collect() : User::query()->whereIn('id', $members->pluck('user_id'))
            ->where('is_active', true)->get(['id', 'name', 'email', 'role'])
            ->each(fn (User $u) => $u->setAttribute('teacher_role', $members->firstWhere('user_id', $u->id)?->role));

        return $own->concat($extra)->keyBy('id');
    }
}
