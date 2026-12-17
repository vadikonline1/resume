{{--
    Insigna (ecusonul) rolului lângă nume sau poză: Candidat, Companie, Recrutor, Administrator.
    $role poate fi un App\Enums\UserRole sau valoarea lui.
--}}
@props(['role'])
@php($role = $role instanceof \App\Enums\UserRole ? $role : \App\Enums\UserRole::from((string) $role))
<span {{ $attributes->merge(['data-test' => 'role-badge']) }}>
    <flux:badge size="sm" :color="$role->badgeColor()" :icon="$role->badgeIcon()" data-role="{{ $role->value }}">{{ $role->badgeLabel() }}</flux:badge>
</span>
