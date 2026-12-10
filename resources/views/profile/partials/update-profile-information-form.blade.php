<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Update Profile Information') }}
        </h2>

    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-6">
        @csrf


        <div>
            <label for="name" class="block font-medium text-sm text-gray-700">{{ __('Name') }}</label>
            <input id="name" name="name" type="text"
                class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full"
                value="{{ old('name', $user->name) }}" required autofocus autocomplete="name">
            @include('layouts.partials.field-errors', ['messages' => $errors->get('name')])
        </div>

        <div>
            <label for="email" class="block font-medium text-sm text-gray-700">{{ __('Email') }}</label>
            <input id="email" type="email"
                class="border-gray-300 bg-gray-100 text-gray-500 rounded-md shadow-sm mt-1 block w-full cursor-not-allowed"
                value="{{ $user->email }}" disabled readonly>
        </div>

        <div class="flex items-center gap-4">
            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>

            @if (session('status') === 'profile-updated')
                <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-gray-600">{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>
