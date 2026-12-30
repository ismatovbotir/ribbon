{{-- Seller navigation, defined once (sidebar + drawer). Employees: Owner only (existing gate, unchanged). --}}
{{-- Until the company is approved, its page is the only item. --}}
@php($seller = Auth::user()->sellers()->first())

@if ($seller?->status !== 'approved')
    <x-panel.nav-group :label="__('sellers.nav.section_company')" :first="true" />
    <x-panel.nav-item :href="route('seller.company')" :active="request()->routeIs('seller.company')" :label="__('sellers.nav.section_company')" icon="building" />
@else

<x-panel.nav-group :label="__('sellers.nav.section_overview')" :first="true" />
<x-panel.nav-item :href="route('seller.dashboard')" :active="request()->routeIs('seller.dashboard')" :label="__('sellers.nav.dashboard')" icon="dashboard" />

<x-panel.nav-group :label="__('sellers.nav.section_catalog')" />
<x-panel.nav-item :href="route('seller.products.index')" :active="request()->routeIs('seller.products.*')" :label="__('sellers.nav.products')" icon="table" />
<x-panel.nav-item :href="route('seller.requests')" :active="request()->routeIs('seller.requests')" :label="__('sellers.nav.requests')" icon="document" :count="\App\Models\OfferRequest::unansweredCountFor($seller)" count-event="new-requests-count" />
<x-panel.nav-item :href="route('seller.analytics')" :active="request()->routeIs('seller.analytics')" :label="__('sellers.nav.analytics')" icon="chart" />

<x-panel.nav-group :label="__('sellers.nav.section_company')" />
<x-panel.nav-item :href="route('seller.profile')" :active="request()->routeIs('seller.profile')" :label="__('sellers.nav.profile')" icon="building" />

@if (Auth::user()->isOwnerOf($seller))
    <x-panel.nav-group :label="__('sellers.nav.section_team')" />
    <x-panel.nav-item :href="route('seller.employees')" :active="request()->routeIs('seller.employees')" :label="__('sellers.nav.employees')" icon="users" />
@endif
@endif
