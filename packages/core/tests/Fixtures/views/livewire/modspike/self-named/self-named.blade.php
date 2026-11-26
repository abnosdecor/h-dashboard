<?php

use Livewire\Component;

new class extends Component
{
    public string $greeting = 'self-named';
};
?>

<div>
    <span>{{ $greeting }}</span>
    @include('livewire.modspike._row', ['label' => 'from-self-named'])
</div>
