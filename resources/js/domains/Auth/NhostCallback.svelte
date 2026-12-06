<script lang="ts">
    type Flow = 'email-verification' | 'password-reset' | 'unknown';

    type Props = {
        flow: Flow;
    };

    let { flow }: Props = $props();

    const copy = {
        'email-verification': {
            title: 'Email verification return received',
            message:
                'You have returned to the Vishwa Guru site from an email verification link. This callback stub does not confirm account status or sign you in yet.',
        },
        'password-reset': {
            title: 'Password reset return received',
            message:
                'You have returned to the Vishwa Guru site from a password reset link. Password changes are not handled by this callback stub.',
        },
        unknown: {
            title: 'Authentication return received',
            message:
                'The Vishwa Guru callback route is reachable. The full authentication flow has not been connected yet.',
        },
    } satisfies Record<Flow, { title: string; message: string }>;

    const content = $derived(copy[flow] ?? copy.unknown);
</script>

<svelte:head>
    <title>{content.title} — Vishwa Guru</title>
    <meta name="referrer" content="no-referrer" />
</svelte:head>

<main
    class="flex min-h-screen flex-col items-center justify-center bg-background px-4 py-12"
    aria-labelledby="auth-callback-title"
>
    <section class="w-full max-w-lg space-y-5 rounded-lg border border-border bg-card p-8 text-center shadow-sm">
        <div class="space-y-2">
            <h1 id="auth-callback-title" class="text-2xl font-semibold tracking-tight">
                {content.title}
            </h1>
            <p class="text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">
                {content.message}
            </p>
        </div>

        <a
            href="/"
            class="inline-flex min-h-10 items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
            Return to Vishwa Guru
        </a>
    </section>
</main>
