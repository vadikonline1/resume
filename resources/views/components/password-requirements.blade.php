{{-- Lista cerințelor parolei, bifate live. Se folosește în interiorul x-data="passwordForm(...)". --}}
<ul class="-mt-3 flex flex-col gap-1 text-sm" data-test="password-requirements" aria-live="polite">
    <template x-for="rule in rules" :key="rule.key">
        <li class="flex items-center gap-2" :class="passes(rule) ? 'text-emerald-600 dark:text-emerald-400' : 'text-zinc-500 dark:text-zinc-400'" :data-test="'password-rule-' + rule.key" :data-ok="passes(rule)">
            <span x-show="passes(rule)"><flux:icon.check-circle variant="mini" /></span>
            <span x-show="! passes(rule)"><flux:icon.x-circle variant="mini" class="opacity-60" /></span>
            <span x-text="rule.label"></span>
        </li>
    </template>
</ul>
