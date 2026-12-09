{{-- Top of a minimal activity page: who organises it. A group shows its own logo and website;
     without a group, the training lead (or the organisation) with the site's logo. --}}
@php($group = $activity->organiserGroup)
@php($logo = $group ? $group->logoUrl() : asset('images/logo-200.webp'))
<header class="minimal-header">
    <div class="container minimal-header-inner">
        @if ($logo)
            <img src="{{ $logo }}" alt="" class="minimal-header-logo" height="56">
        @endif
        <div class="minimal-header-text">
            <span class="minimal-header-label">Georganiseerd door</span>
            <strong class="minimal-header-name">{{ $activity->organiserName() }}</strong>
            @if ($group?->website)
                <a href="{{ $group->website }}" target="_blank" rel="noopener" class="minimal-header-link">{{ $group->websiteLabel() }}</a>
            @endif
        </div>
    </div>
</header>
