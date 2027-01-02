{{-- Shop name and address on wage prints --}}
<div style="text-align: center">
    @if($businessLogo)<img src="{{ $businessLogo }}" alt="" style="height: 52px; max-width: 200px; margin: 0 auto 2px; object-fit: contain; display: block">@endif
    <div style="font-size: 17px; font-weight: 800">{{ strtoupper($businessName) }}</div>
    @if($branch)
        <div>{{ implode(', ', array_filter([$branch->address, $branch->city, $branch->state])) }}</div>
        @if($branch->phone)<div>Ph: {{ $branch->phone }}</div>@endif
    @endif
</div>
