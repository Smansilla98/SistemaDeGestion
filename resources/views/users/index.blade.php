@extends('layouts.app')

@section('title', 'Gestión de Usuarios')

@section('content')
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h1 class="text-white mb-2" style="font-weight: 700; font-size: 2.5rem;"><i class="bi bi-people"></i> Gestión de Usuarios</h1>
        </div>
        <a href="{{ route('users.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuevo Usuario
        </a>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('users.index') }}" class="row g-3">
            <div class="col-md-4">
                <label for="search" class="form-label">Buscar</label>
                <input type="text" class="form-control" id="search" name="search" 
                       value="{{ request('search') }}" placeholder="Nombre o usuario...">
            </div>
            <div class="col-md-3">
                <label for="role" class="form-label">Rol</label>
                <select class="form-select" id="role" name="role">
                    <option value="">Todos los roles</option>
                    @foreach($roles as $role)
                        <option value="{{ $role }}" {{ request('role') === $role ? 'selected' : '' }}>
                            {{ $role }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-search"></i> Buscar
                </button>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <a href="{{ route('users.index') }}" class="btn btn-outline-secondary w-100">
                    <i class="bi bi-x-circle"></i> Limpiar
                </a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        @if($users->count() > 0)
        <div class="table-responsive rtbl-cards">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Usuario</th>
                        <th>Rol</th>
                        <th>Mesas Asignadas</th>
                        <th>Estado</th>
                        <th>Último Acceso</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($users as $user)
                    <tr>
                        <td data-label="Nombre">
                            <div class="d-flex align-items-center justify-content-end">
                                <div class="avatar-circle me-2" style="width: 40px; height: 40px; border-radius: 50%; background: linear-gradient(135deg, #111111, #000000); display: flex; align-items: center; justify-content: center; color: white; font-weight: 700;">
                                    {{ strtoupper(substr($user->name, 0, 1)) }}
                                </div>
                                <strong>{{ $user->name }}</strong>
                            </div>
                        </td>
                        <td data-label="Usuario">{{ $user->username }}</td>
                        <td data-label="Rol">
                            @php
                                $roleColors = [
                                    'SUPERADMIN' => 'dark',
                                    'ADMIN' => 'danger',
                                    'GERENTE' => 'info',
                                    'SUPERVISOR' => 'warning',
                                    'ENCARGADO' => 'info',
                                    'MOZO' => 'primary',
                                    'COCINA' => 'secondary',
                                    'CAJERO' => 'success',
                                ];
                                $color = $roleColors[$user->role] ?? 'secondary';
                            @endphp
                            <span class="badge bg-{{ $color }}">{{ $user->role }}</span>
                        </td>
                        <td data-label="Mesas Asignadas">
                            @if($user->role === 'MOZO')
                                <span class="badge bg-info">{{ $user->table_sessions_as_waiter_count ?? 0 }} activas</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td data-label="Estado">
                            @if($user->is_active)
                                <span class="badge bg-success">Activo</span>
                            @else
                                <span class="badge bg-secondary">Inactivo</span>
                            @endif
                        </td>
                        <td data-label="Último Acceso">
                            @php
                                $lastLogin = null;
                                if ($user->last_login_at) {
                                    try {
                                        // Intentar convertir a Carbon si es string
                                        $lastLogin = is_string($user->last_login_at) 
                                            ? \Carbon\Carbon::parse($user->last_login_at) 
                                            : $user->last_login_at;
                                    } catch (\Exception $e) {
                                        $lastLogin = null;
                                    }
                                }
                            @endphp
                            @if($lastLogin)
                                <small class="text-muted">{{ $lastLogin->diffForHumans() }}</small>
                            @else
                                <small class="text-muted">Nunca</small>
                            @endif
                        </td>
                        <td data-label="" class="rtbl-actions text-end">
                            <div class="btn-group" role="group">
                                <a href="{{ route('users.show', $user) }}" class="btn btn-sm btn-outline-info" title="Ver detalles">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a href="{{ route('users.edit', $user) }}" class="btn btn-sm btn-outline-primary" title="Editar">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-danger" 
                                        onclick="confirmDeleteUser({{ $user->id }}, {{ Js::from($user->name) }})" 
                                        title="Eliminar"
                                        {{ $user->id === auth()->id() ? 'disabled' : '' }}>
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                            <form id="deleteUserForm{{ $user->id }}" action="{{ route('users.destroy', $user) }}" method="POST" class="d-none">
                                @csrf
                                @method('DELETE')
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-center mt-4">
            {{ $users->links() }}
        </div>
        @else
        <div class="alert alert-info text-center">
            <i class="bi bi-info-circle"></i> No se encontraron usuarios.
        </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function confirmDeleteUser(userId, userName) {
    Swal.fire({
        title: `¿Eliminar usuario "${userName}"?`,
        text: "Esta acción no se puede deshacer.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#b3261e',
        cancelButtonColor: '#7b7d84',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            document.getElementById(`deleteUserForm${userId}`).submit();
        }
    });
}
</script>
@endpush
@endsection

