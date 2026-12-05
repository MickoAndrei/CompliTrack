# Laravel Blade & Tailwind CSS Implementation Guide

## 1. Pre-Implementation Inspection Rules

Before writing code or recommending packages in a CompliTrack Laravel repository:
1. Inspect `composer.json` and `package.json` to confirm installed Laravel, Tailwind CSS (`v4` vs `v3`), Alpine.js / Livewire, and `mallardduck/blade-lucide-icons` versions.
2. Inspect existing `resources/views/layouts/` and `resources/views/components/` to integrate with existing application shells rather than creating duplicate layout hierarchies.
3. Never introduce deprecated Laravel helpers, unverified third-party UI kits, or inline secret/token exposure in Blade attributes.

---

## 2. Semantic Design Tokens (`resources/css/app.css` — Tailwind CSS v4)

```css
@import "tailwindcss";
@custom-variant dark (&:where(.dark, .dark *));

:root {
  --bg: #F8FAFC;
  --surface: #FFFFFF;
  --surface-secondary: #F1F5F9;
  --surface-elevated: #FFFFFF;

  --text-primary: #0F172A;
  --text-secondary: #334155;
  --text-muted: #526071;
  --text-disabled: #94A3B8;

  --border-subtle: #E2E8F0;
  --border-strong: #CBD5E1;
  --border-control: #64748B;

  /* Provisional USTP Institutional Primary Accent — Confirm with USTP Brand/QMS */
  --accent: #1B4965;
  --accent-hover: #13354A;
  --accent-pressed: #0D2535;
  --accent-fg: #FFFFFF;
  --accent-subtle: #EBF3F9;

  --focus-ring: #1D4ED8;
  --state-hover: #F1F5F9;
  --state-pressed: #E2E8F0;
  --state-disabled-bg: #F1F5F9;

  --success: #15693B;
  --success-subtle: #ECFDF3;
  --success-fg: #FFFFFF;

  --warning: #92400E;
  --warning-border: #B45309;
  --warning-subtle: #FFFBEB;
  --warning-fg: #FFFFFF;

  --error: #B91C1C;
  --error-subtle: #FEF2F2;
  --error-fg: #FFFFFF;

  --info: #1D4ED8;
  --info-subtle: #EFF6FF;
  --info-fg: #FFFFFF;
}

.dark {
  --bg: #0F141A;
  --surface: #161D26;
  --surface-secondary: #1E2733;
  --surface-elevated: #232E3C;

  --text-primary: #F1F5F9;
  --text-secondary: #CBD5E1;
  --text-muted: #94A3B8;
  --text-disabled: #64748B;

  --border-subtle: #273342;
  --border-strong: #3B4B5E;
  --border-control: #7C8FA6;

  --accent: #6BB5E0;
  --accent-hover: #86C5E9;
  --accent-pressed: #52A2D1;
  --accent-fg: #091520;
  --accent-subtle: #172C3D;

  --focus-ring: #93C5FD;
  --state-hover: #1E2733;
  --state-pressed: #273342;
  --state-disabled-bg: #1A222C;

  --success: #4ADE80;
  --success-subtle: #102A1E;
  --success-fg: #052E16;

  --warning: #FBBF24;
  --warning-border: #F59E0B;
  --warning-subtle: #2E2009;
  --warning-fg: #1C1102;

  --error: #F87171;
  --error-subtle: #321518;
  --error-fg: #2B090C;

  --info: #60A5FA;
  --info-subtle: #15253E;
  --info-fg: #091933;
}

@theme inline {
  --color-bg: var(--bg);
  --color-surface: var(--surface);
  --color-surface-secondary: var(--surface-secondary);
  --color-surface-elevated: var(--surface-elevated);

  --color-text-primary: var(--text-primary);
  --color-text-secondary: var(--text-secondary);
  --color-text-muted: var(--text-muted);
  --color-text-disabled: var(--text-disabled);

  --color-border-subtle: var(--border-subtle);
  --color-border-strong: var(--border-strong);
  --color-border-control: var(--border-control);

  --color-accent: var(--accent);
  --color-accent-hover: var(--accent-hover);
  --color-accent-pressed: var(--accent-pressed);
  --color-accent-fg: var(--accent-fg);
  --color-accent-subtle: var(--accent-subtle);

  --color-focus-ring: var(--focus-ring);
  --color-state-hover: var(--state-hover);
  --color-state-pressed: var(--state-pressed);
  --color-state-disabled-bg: var(--state-disabled-bg);

  --color-success: var(--success);
  --color-success-subtle: var(--success-subtle);
  --color-success-fg: var(--success-fg);

  --color-warning: var(--warning);
  --color-warning-border: var(--warning-border);
  --color-warning-subtle: var(--warning-subtle);
  --color-warning-fg: var(--warning-fg);

  --color-error: var(--error);
  --color-error-subtle: var(--error-subtle);
  --color-error-fg: var(--error-fg);

  --color-info: var(--info);
  --color-info-subtle: var(--info-subtle);
  --color-info-fg: var(--info-fg);

  --font-sans: "Inter", ui-sans-serif, system-ui, -apple-system, sans-serif;
}

@layer base {
  body {
    @apply bg-bg text-text-primary font-sans text-base leading-normal antialiased;
  }

  :focus-visible {
    @apply outline-2 outline-offset-2 outline-focus-ring;
  }
}

@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important;
    scroll-behavior: auto !important;
  }
}
```

### Anti-FOUC Theme Script (`<head>`)

```html
<script>
  (function () {
    let saved = null;
    try { saved = localStorage.getItem('complitrack_theme'); } catch (_) { /* storage unavailable */ }
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    if (saved === 'dark' || ((!saved || saved === 'system') && prefersDark)) {
      document.documentElement.classList.add('dark');
    }
  })();
</script>
```

---

## 3. Core Reusable Blade Components

### A. Accessible Button (`resources/views/components/ui/button.blade.php`)

```blade
@props([
    'variant' => 'primary', // primary | secondary | ghost | danger
    'type' => 'button',
    'href' => null,
])

@php
  $base = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-lg px-4 py-2 text-base font-medium transition-colors duration-150 disabled:cursor-not-allowed disabled:opacity-50';
  $variants = [
      'primary'   => 'bg-accent text-accent-fg hover:bg-accent-hover active:bg-accent-pressed',
      'secondary' => 'border border-border-strong bg-surface text-text-primary hover:bg-state-hover active:bg-state-pressed',
      'ghost'     => 'bg-transparent text-text-secondary hover:bg-state-hover hover:text-text-primary',
      'danger'    => 'bg-error text-error-fg hover:opacity-95',
  ];
  $classes = $base . ' ' . ($variants[$variant] ?? $variants['primary']);
@endphp

@if ($href)
  <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
  </a>
@else
  <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
  </button>
@endif
```

### B. Non-Color Semantic Status Badge (`resources/views/components/ui/status-badge.blade.php`)

```blade
@props([
    'tone' => 'neutral', // neutral | info | success | warning | error
    'icon' => null,
])

@php
  $tones = [
      'neutral' => 'border-border-strong bg-surface-secondary text-text-secondary',
      'info'    => 'border-info/30 bg-info-subtle text-info',
      'success' => 'border-success/30 bg-success-subtle text-success',
      'warning' => 'border-warning-border/40 bg-warning-subtle text-warning',
      'error'   => 'border-error/30 bg-error-subtle text-error',
  ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold ' . ($tones[$tone] ?? $tones['neutral'])]) }}>
  @if ($icon)
    <x-dynamic-component :component="'lucide-' . $icon" class="size-3.5 shrink-0" aria-hidden="true" />
  @endif
  <span>{{ $slot }}</span>
</span>
```

### C. Click/Tap/Keyboard Accessible Contextual Help (`resources/views/components/ui/contextual-help.blade.php`)

```blade
@props([
    'title' => 'Workflow Guidance',
])

<div x-data="{ open: false }" @keydown.escape="open = false; $refs.helpTrigger.focus()" class="relative inline-flex items-center">
  <button
    type="button"
    x-ref="helpTrigger"
    @click="open = !open"
    :aria-expanded="open.toString()"
    aria-label="Help: {{ $title }}"
    class="inline-flex size-11 items-center justify-center rounded-lg text-text-muted transition-colors hover:bg-state-hover hover:text-text-primary"
  >
    <x-lucide-help-circle class="size-[18px]" aria-hidden="true" />
  </button>

  <div
    x-show="open"
    x-cloak
    @click.outside="open = false"
    role="region"
    aria-label="{{ $title }}"
    class="absolute left-0 top-full z-30 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-xl border border-border-strong bg-surface-elevated p-4 text-sm text-text-secondary shadow-md"
  >
    <div class="mb-1.5 flex items-center justify-between gap-2">
      <p class="font-semibold text-text-primary">{{ $title }}</p>
      <button
        type="button"
        @click="open = false; $refs.helpTrigger.focus()"
        aria-label="Close help"
        class="inline-flex size-11 items-center justify-center rounded-md text-text-muted hover:bg-state-hover hover:text-text-primary"
      >
        <x-lucide-x class="size-4" aria-hidden="true" />
      </button>
    </div>
    <div class="leading-relaxed">
      {{ $slot }}
    </div>
  </div>
</div>
```

### D. Accessible Form Field Wrapper (`resources/views/components/ui/field.blade.php`)

```blade
@props([
    'name',
    'label',
    'required' => false,
    'hint' => null,
])

@php
  $errorId = $name . '-error';
  $hintId = $name . '-hint';
  $hasError = $errors->has($name);
@endphp

<div class="flex flex-col gap-1.5">
  <label for="{{ $name }}" class="text-sm font-medium text-text-secondary">
    {{ $label }}
    <span class="font-normal text-text-muted">{{ $required ? '(Required)' : '(Optional)' }}</span>
  </label>

  {{ $slot }}

  @if ($hint && !$hasError)
    <p id="{{ $hintId }}" class="text-sm text-text-muted">{{ $hint }}</p>
  @endif

  @error($name)
    <p id="{{ $errorId }}" role="alert" class="flex items-center gap-1.5 text-sm font-medium text-error">
      <x-lucide-alert-circle class="size-4 shrink-0" aria-hidden="true" />
      <span>{{ $message }}</span>
    </p>
  @enderror
</div>
```

---

## 4. Security, Real-Time & ONLYOFFICE Frontend Rules

1. **Authorization Gates**: Wrap conditional controls in `@can(...)` directives, and still enforce every policy in Laravel controllers/FormRequests—never rely on hidden buttons for security.
2. **Escaping & CSV Safety**: Escape untrusted text in its output context; Blade HTML escaping is not CSV protection. Use server-scoped exports with CSV writer escaping and neutralize formula-like untrusted text (including leading whitespace/control characters), preserving legitimate numeric values. Authorize generation and delivery, redact secrets and log exports.
3. **Socket.IO Reconnection & Revocation (`VER-02`, `DES-07`)**: Subscribe only to server-authorized user/cluster channels. On `session.revoked`, lock the affected session and require re-authentication; on `grant.revoked`, remove only affected views, subscriptions and editors, returning to an authorized workspace or safe 403. Revalidate on reconnect. Server enforcement is authoritative even if the socket event is missed.
4. **ONLYOFFICE Container (`SCR-075`, `SCR-103`, `SCR-113`)**: Initialize the editor using short-lived server-issued tokens and display an explicit `Read-Only Controlled Reference` or `Authorized Working Copy` header banner above the frame.

## 5. Integration checks (examples are not production-tested)

The field wrapper requires caller inputs to supply matching unique IDs, `required`, `aria-invalid` and `aria-describedby` for the rendered error/hint; verify association in DOM tests. Disabled links must not navigate: use a native disabled button where appropriate or remove href and enforce disabled activation. Popovers must remain within viewport; use existing tested placement/focus primitives. Listen for OS theme changes when System is selected; persist explicit preferences and support storage denial. Do not paste examples blindly: inspect CSP, Alpine installation, Tailwind version, token mappings (including charts, role aliases and overlay/shadow/radius tokens), and actual component behavior. Keep all state-changing routes protected server-side.
