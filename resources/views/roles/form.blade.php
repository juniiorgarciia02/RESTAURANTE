@php
    // Agrupa y rotula los permisos según la definición del seeder
    $definitions = \Database\Seeders\RolesAndPermissionsSeeder::PERMISSIONS;
    $labels = collect($definitions)->collapse();
    $groupOf = collect($definitions)->flatMap(fn ($perms, $group) => collect($perms)->keys()->mapWithKeys(fn ($p) => [$p => $group]));

    $grouped = $permissions->groupBy(fn ($permission) => $groupOf[$permission->name] ?? 'Otros');
@endphp

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <label>Nombre del Rol</label>
        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
            value="{{ old('name', $role->name ?? '') }}" style="max-width: 400px;">
        @error('name')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h6 class="text-uppercase text-muted mb-0"><i class="fas fa-key mr-1"></i> Permisos</h6>
        <div>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleAllPermissions(true)">
                Marcar todos
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllPermissions(false)">
                Desmarcar todos
            </button>
        </div>
    </div>

    <div class="card-body">
        @foreach ($grouped as $group => $groupPermissions)
            <div class="permission-section">
                <div class="permission-section-header">
                    <span>{{ $group }}</span>
                    <button type="button" class="btn-link-toggle" data-group="{{ \Illuminate\Support\Str::slug($group) }}"
                        onclick="togglePermissionGroup('{{ \Illuminate\Support\Str::slug($group) }}')">
                        seleccionar todo
                    </button>
                </div>

                <div class="permission-chips">
                    @foreach ($groupPermissions as $permission)
                        @php $isChecked = isset($role) && $role->hasPermissionTo($permission->name); @endphp
                        <label class="perm-chip {{ $isChecked ? 'active' : '' }}">
                            <input type="checkbox" class="permission-checkbox group-{{ \Illuminate\Support\Str::slug($group) }}"
                                name="permissions[]" value="{{ $permission->name }}"
                                onchange="this.closest('label').classList.toggle('active', this.checked)"
                                {{ $isChecked ? 'checked' : '' }}>
                            <span title="{{ $permission->name }}">{{ $labels[$permission->name] ?? $permission->name }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</div>

<style>
    .permission-section {
        padding: .75rem 0;
        border-bottom: 1px solid #f1f3f6;
    }

    .permission-section:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }

    .permission-section-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-weight: 600;
        font-size: .82rem;
        text-transform: uppercase;
        letter-spacing: .03em;
        color: #8892a0;
        margin-bottom: .5rem;
    }

    .btn-link-toggle {
        border: none;
        background: none;
        color: #007bff;
        font-size: .75rem;
        text-transform: none;
        letter-spacing: 0;
        padding: 0;
        cursor: pointer;
    }

    .btn-link-toggle:hover {
        text-decoration: underline;
    }

    .permission-chips {
        display: flex;
        flex-wrap: wrap;
        gap: .4rem;
    }

    .perm-chip {
        display: inline-flex;
        align-items: center;
        border: 1px solid #dee2e6;
        border-radius: 999px;
        padding: .3rem .8rem;
        font-size: .8rem;
        color: #5a6472;
        cursor: pointer;
        margin: 0;
        transition: all .1s ease;
        user-select: none;
    }

    .perm-chip input {
        display: none;
    }

    .perm-chip.active {
        background: #eaf2ff;
        border-color: #7fb3ff;
        color: #0d6efd;
        font-weight: 600;
    }
</style>

<script>
    function togglePermissionGroup(group) {
        let boxes = document.querySelectorAll('.group-' + CSS.escape(group));
        let allChecked = Array.from(boxes).every(b => b.checked);

        boxes.forEach(function(el) {
            el.checked = !allChecked;
            el.closest('label').classList.toggle('active', el.checked);
        });
    }

    function toggleAllPermissions(checked) {
        document.querySelectorAll('.permission-checkbox').forEach(function(el) {
            el.checked = checked;
            el.closest('label').classList.toggle('active', checked);
        });
    }
</script>
