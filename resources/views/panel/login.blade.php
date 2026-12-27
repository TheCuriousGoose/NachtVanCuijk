<x-layouts.panel-guest title="Login">
    <form class="login__form" method="POST" action="{{ route('panel.login') }}">
        @csrf
        <h1 class="login__title">Login</h1>
        <x-form.field name="username" label="Username">
            <x-form.input autocomplete="username" placeholder="Enter username..." required autofocus />
        </x-form.field>
        <x-form.field name="password" label="Password">
            <x-form.input type="password" autocomplete="current-password" placeholder="Enter password..." required />
        </x-form.field>
        <x-button variant="block">Login</x-button>
    </form>
</x-layouts.panel-guest>
