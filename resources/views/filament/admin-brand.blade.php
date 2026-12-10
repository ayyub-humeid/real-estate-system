@php($isRtl = app()->getLocale() === 'ar')

<div class="flex items-center gap-x-3">
    <img src="{{ asset('qawamix-mark.svg') }}" alt="{{ __('auth_login.brand') }}" class="h-10 w-10 object-contain" />
    <span class="flex flex-col leading-tight">
        <span @class([
            'text-gray-900 dark:text-white font-extrabold',
            'text-xl' => $isRtl,
            'text-base tracking-[0.18em]' => ! $isRtl,
        ])>{{ __('auth_login.brand') }}</span>
        <span class="text-[0.65rem] font-semibold tracking-[0.2em] text-gray-500 dark:text-gray-400">{{ __('auth_login.brand', [], $isRtl ? 'en' : 'ar') }}</span>
    </span>
</div>
