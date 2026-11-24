<section>
    <header>
        <h2 class="profile-card-title">
            {{ __('Profile Information') }}
        </h2>

        <p class="profile-card-description">
            {{ __("Update your account's profile information and username.") }}
        </p>
    </header>


    <form method="post" action="{{ route('profile.update') }}" style="display: grid; gap: 16px;">
        @csrf
        @method('patch')

        <x-ui.field :label="__('Name')" for="name" name="name" :required="true">
            <x-ui.input id="name" name="name" type="text" :value="old('name', $user->name)" required autofocus autocomplete="name" />
        </x-ui.field>

        <div>
            <x-ui.field :label="__('Username')" for="username" name="username" :required="true">
                <x-ui.input id="username" name="username" type="text" :value="old('username', $user->username)" required autocomplete="username" />
            </x-ui.field>

        </div>

        <div style="display: flex; align-items: center; gap: 12px;">
            <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    style="margin: 0; font-size: 13px; color: #475569;"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>
