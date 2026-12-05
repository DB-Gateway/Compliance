<nav class="mt-4 flex flex-wrap gap-2" aria-label="Users and roles" @if ($active === 'users') data-filter-region="users-section-nav" @endif>
    <x-ui.button :href="route('admin.users.index', $directoryQuery ?? [])"
        :variant="$active === 'users' ? 'navy' : 'ghost'" :aria-current="$active === 'users' ? 'page' : null">
        Users
    </x-ui.button>
    <x-ui.button :href="route('admin.roles.index', $directoryQuery ?? [])"
        :variant="$active === 'roles' ? 'navy' : 'ghost'" :aria-current="$active === 'roles' ? 'page' : null">
        Roles
    </x-ui.button>
</nav>
