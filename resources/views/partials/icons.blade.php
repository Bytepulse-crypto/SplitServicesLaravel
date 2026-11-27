@php
    $icons = [
        'install' => '<svg viewBox="0 0 48 48" fill="none" aria-hidden="true"><rect x="8" y="14" width="32" height="20" rx="3" stroke="currentColor" stroke-width="2"/><path d="M14 24h20M24 14v20" stroke="currentColor" stroke-width="2"/><path d="M18 38h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'repair' => '<svg viewBox="0 0 48 48" fill="none" aria-hidden="true"><path d="M18 30l-8 8 4 4 8-8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M28 8l12 12-10 10-12-12L28 8z" stroke="currentColor" stroke-width="2"/><circle cx="33" cy="13" r="2" fill="currentColor"/></svg>',
        'service' => '<svg viewBox="0 0 48 48" fill="none" aria-hidden="true"><circle cx="24" cy="24" r="10" stroke="currentColor" stroke-width="2"/><path d="M24 10v4M24 34v4M10 24h4M34 24h4M14 14l3 3M31 31l3 3M14 34l3-3M31 17l3-3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'clean' => '<svg viewBox="0 0 48 48" fill="none" aria-hidden="true"><path d="M12 32c4-8 8-12 12-12s8 4 12 12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M24 12v8M18 16l6 4 6-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="24" cy="36" r="3" fill="currentColor"/></svg>',
        'maintain' => '<svg viewBox="0 0 48 48" fill="none" aria-hidden="true"><path d="M24 8v4M24 36v4M8 24h4M36 24h4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><rect x="16" y="16" width="16" height="16" rx="3" stroke="currentColor" stroke-width="2"/><path d="M20 24h8" stroke="currentColor" stroke-width="2"/></svg>',
        'commercial' => '<svg viewBox="0 0 48 48" fill="none" aria-hidden="true"><path d="M10 38V18l14-8 14 8v20" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M18 38V26h12v12" stroke="currentColor" stroke-width="2"/><path d="M22 18h4M22 22h4" stroke="currentColor" stroke-width="2"/></svg>',
    ];
@endphp
{!! $icons[$name] ?? '' !!}
