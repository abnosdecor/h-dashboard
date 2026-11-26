<?php

use Livewire\Component;

new class extends Component
{
    public int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }
};
?>

<div>
    <span>zap-form:{{ $count }}</span>
    @include('modspike.partial', ['label' => 'from-zap'])
</div>
