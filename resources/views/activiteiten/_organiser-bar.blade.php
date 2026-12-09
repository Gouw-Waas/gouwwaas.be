{{-- Top of a minimal activity page: who organises it (Activity::organiser): the group or district
     of the team account that created it, with its logo and website, else the organisation. --}}
@php($organiser = $activity->organiser())
<header class="minimal-header">
    <div class="container minimal-header-inner">
        @if ($organiser['logo'])
            <img src="{{ $organiser['logo'] }}" alt="" class="minimal-header-logo" height="56">
        @endif
        <div class="minimal-header-text">
            <span class="minimal-header-label">Georganiseerd door</span>
            <strong class="minimal-header-name">{{ $organiser['name'] }}</strong>
            @if ($organiser['website'])
                <a href="{{ $organiser['website'] }}" target="_blank" rel="noopener" class="minimal-header-link">{{ $organiser['website_label'] ?? $organiser['website'] }}</a>
            @endif
        </div>
    </div>
</header>
