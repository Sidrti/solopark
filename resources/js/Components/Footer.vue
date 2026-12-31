<script setup>
import { Link } from '@inertiajs/vue3';
import BrandMark from '@/Components/BrandMark.vue';

const year = new Date().getFullYear();
</script>

<template>
    <footer class="border-t border-[#223754] bg-[#0a1931] text-slate-300">
        <div class="bg-[#101f38]">
            <div class="mx-auto flex max-w-7xl flex-col items-start justify-between gap-5 px-4 py-7 sm:flex-row sm:items-center sm:px-6 lg:px-8">
                <div>
                    <h2 class="text-xl font-extrabold tracking-tight text-white sm:text-2xl">Need a hand with parking?</h2>
                    <p class="mt-1 text-sm leading-6">Get help with finding a spot, managing a booking, or listing your space.</p>
                </div>
                <Link :href="route('contact-us')" class="inline-flex shrink-0 items-center gap-4 rounded-xl bg-white px-4 py-3 text-sm font-bold text-[#142541] transition hover:bg-blue-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-300">
                    Contact support <span aria-hidden="true">→</span>
                </Link>
            </div>
        </div>

        <div class="footer-divider" aria-hidden="true"></div>

        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="grid gap-8 py-10 md:grid-cols-[1fr_1.65fr] md:gap-12 md:py-14">
                <div>
                    <Link :href="route('home')" aria-label="SoloPark home" class="footer-link inline-flex">
                        <BrandMark />
                    </Link>
                    <p class="mt-4 max-w-xs text-sm leading-6">
                        SoloPark connects drivers looking for parking with local hosts who have spots to share.
                    </p>
                </div>

                <nav aria-label="Footer" class="grid grid-cols-2 gap-x-5 gap-y-7 sm:grid-cols-[1fr_1fr_1.2fr]">
                    <div>
                        <h2 class="mb-3 text-sm font-bold text-white">For drivers</h2>
                        <ul class="space-y-3 text-sm">
                            <li><a :href="route('home') + '#find-parking'" class="footer-link">Find parking</a></li>
                            <li><Link :href="route('parking-requests.create')" class="footer-link">Request parking</Link></li>
                            <li><Link :href="route('bookings.history')" class="footer-link">My bookings</Link></li>
                        </ul>
                    </div>

                    <div>
                        <h2 class="mb-3 text-sm font-bold text-white">For hosts</h2>
                        <ul class="space-y-3 text-sm">
                            <li><Link :href="route('list-spot')" class="footer-link">List your spot</Link></li>
                            <li><Link :href="route('spots.my-listings')" class="footer-link">My listings</Link></li>
                        </ul>
                    </div>

                    <div class="col-span-2 sm:col-span-1">
                        <h2 class="mb-3 text-sm font-bold text-white">Get in touch</h2>
                        <address class="space-y-3 text-sm leading-5 not-italic">
                            <a href="mailto:contact@solopark.ca" class="footer-link block w-fit">contact@solopark.ca</a>
                            <a href="tel:+16474950720" class="footer-link block w-fit">(647) 495-0720</a>
                            <p>200 Matheson Blvd W<br>Mississauga, ON L5R 3L7</p>
                        </address>
                    </div>
                </nav>
            </div>

            <div class="flex flex-col gap-3 border-t border-[#263952] py-5 text-xs sm:flex-row sm:items-center sm:justify-between">
                <p>© {{ year }} SoloPark. All rights reserved.</p>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                    <Link :href="route('terms')" class="footer-link">Terms of Service</Link>
                    <span class="inline-flex items-center gap-2 text-slate-400">
                        <svg aria-hidden="true" focusable="false" viewBox="0 0 60 30" class="h-3.5 w-7 shrink-0 rounded-[2px]">
                            <path fill="#fff" d="M0 0h60v30H0z" />
                            <path fill="#d80621" d="M0 0h15v30H0zM45 0h15v30H45z" />
                            <path fill="#d80621" d="m30 3 2.1 4.3 1.8-1 0.1 5.2 2.8-1.6-.7 3.6 2.7-.7-1.3 2.1 1.5 1.2-6.6 5.2.4 1.7-2.4-.4.2 4.2h-1.6l.2-4.2-2.4.4.4-1.7-6.6-5.2 1.5-1.2-1.3-2.1 2.7.7-.7-3.6 2.8 1.6.1-5.2 1.8 1z" />
                        </svg>
                        Proudly Canadian
                    </span>
                </div>
            </div>
        </div>
    </footer>
</template>

<style scoped>
.footer-divider {
    position: relative;
    height: clamp(1.25rem, 3vw, 2.5rem);
}

.footer-divider::before,
.footer-divider::after {
    position: absolute;
    inset: 0;
    content: '';
}

.footer-divider::before {
    background: #101f38;
    clip-path: polygon(0 0, 100% 0, 100% 30%, 0 100%);
}

.footer-divider::after {
    background: repeating-linear-gradient(90deg, rgb(181 216 255 / 45%) 0 0.85rem, transparent 0.85rem 1.55rem);
    clip-path: polygon(0 85%, 100% 15%, 100% calc(15% + 2px), 0 calc(85% + 2px));
}

.footer-link {
    border-radius: 0.15rem;
    transition: color 150ms ease;
}

.footer-link:hover {
    color: white;
    text-decoration: underline;
    text-underline-offset: 0.25rem;
}

.footer-link:focus-visible {
    outline: 2px solid #93c5fd;
    outline-offset: 4px;
}
</style>
