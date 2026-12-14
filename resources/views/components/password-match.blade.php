{{-- Confirmarea parolei, verificată live. Se folosește în interiorul x-data="passwordForm(...)". --}}
<p class="-mt-3 flex items-center gap-2 text-sm" x-show="password_confirmation !== ''" x-cloak data-test="password-match" :data-ok="confirmed"
   :class="confirmed ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'">
    <span x-show="confirmed"><flux:icon.check-circle variant="mini" /></span>
    <span x-show="! confirmed"><flux:icon.x-circle variant="mini" /></span>
    <span x-text="confirmed ? @js(__('Passwords match')) : @js(__('Passwords do not match'))"></span>
</p>
