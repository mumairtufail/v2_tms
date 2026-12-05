@props(['type', 'record'])
<x-status-switch
    :action="route('v2.active.'.$type, ['company' => app('current.company')->slug, 'id' => $record->id])"
    :on="! $record->isInactive()"
    :name="'active-'.$type.'-'.$record->id"
    :fields="['active' => $record->isInactive() ? 1 : 0]"
    :editable="auth()->user()->hasPermission($record->activeModule(), 'delete')"
    message="It will no longer be offered for anything new. You can activate it again later."
    {{ $attributes }}
/>
