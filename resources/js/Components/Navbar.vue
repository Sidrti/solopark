<script setup>
import { Link, router } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';
import BrandMark from '@/Components/BrandMark.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';

defineProps({
    canLogin: { type: Boolean, default: true },
    canRegister: { type: Boolean, default: true },
    isSticky: { type: Boolean, default: true },
    containerClass: { type: String, default: 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8' },
});

const navigation = ref(null);
const menuButton = ref(null);
const showingMobileMenu = ref(false);
const accountLinks = [
    { name: 'My bookings', routeName: 'bookings.history' },
    { name: 'My listings', routeName: 'spots.my-listings' },
    { name: 'Profile', routeName: 'profile.edit' },
];

const closeMenu = () => { showingMobileMenu.value = false; };
const closeOnEscape = () => {
    if (!showingMobileMenu.value) return;
    closeMenu();
    menuButton.value?.focus();
};
const closeOnOutsideClick = (event) => {
    if (showingMobileMenu.value && !navigation.value?.contains(event.target)) closeMenu();
};

let unsubscribe;
onMounted(() => {
    document.addEventListener('pointerdown', closeOnOutsideClick);
    unsubscribe = router.on('navigate', closeMenu);
});
onUnmounted(() => {
    document.removeEventListener('pointerdown', closeOnOutsideClick);
    unsubscribe?.();
});
</script>

<template>
    <nav ref="navigation" aria-label="Main navigation" @keydown.esc="closeOnEscape"
        :class="[isSticky ? 'sticky top-0' : 'relative flex-shrink-0', 'z-50 border-b border-[#29415e] bg-[#0a1931] text-white']">
        <div :class="['w-full', containerClass]">
            <div class="flex h-[72px] items-center justify-between gap-2 sm:gap-4">
                <Link :href="route('home')" aria-label="SoloPark home" class="nav-focus shrink-0 rounded-lg" @click="closeMenu">
                    <BrandMark :class="{ 'nav-brand-compact': $slots.center }" />
                </Link>

                <slot name="center">
                    <div class="hidden items-center gap-1 lg:flex">
                        <a :href="route('home') + '#find-parking'" class="nav-link nav-focus">Find parking</a>
                        <a :href="route('home') + '#how-it-works'" class="nav-link nav-focus">How it works</a>
                        <Link :href="route('contact-us')" class="nav-link nav-focus" :aria-current="route().current('contact-us') ? 'page' : undefined">Support</Link>
                    </div>
                </slot>

                <div :class="[$slots.center ? 'md:flex' : 'lg:flex', 'hidden shrink-0 items-center gap-2']">
                    <Link :href="route('list-spot')" :class="[$slots.center ? 'hidden lg:inline-flex' : 'inline-flex', 'nav-cta nav-focus']">
                        List your spot <span aria-hidden="true">→</span>
                    </Link>
                    <Dropdown v-if="canLogin && $page.props.auth?.user" align="right" width="48">
                        <template #trigger>
                            <button type="button" class="nav-link nav-focus inline-flex max-w-36 items-center gap-2">
                                <span class="truncate">{{ $page.props.auth.user.name }}</span>
                                <span aria-hidden="true">⌄</span>
                            </button>
                        </template>
                        <template #content>
                            <DropdownLink v-for="item in accountLinks" :key="item.routeName" :href="route(item.routeName)">{{ item.name }}</DropdownLink>
                            <DropdownLink :href="route('logout')" method="post" as="button">Log out</DropdownLink>
                        </template>
                    </Dropdown>
                    <template v-else-if="!$page.props.auth?.user">
                        <Link v-if="canLogin" :href="route('login')" class="nav-link nav-focus">Log in</Link>
                        <Link v-if="canRegister" :href="route('register')" :class="[$slots.center ? 'hidden xl:inline-flex' : 'inline-flex', 'nav-secondary nav-focus']">Sign up</Link>
                    </template>
                </div>

                <button ref="menuButton" type="button" :aria-expanded="showingMobileMenu" aria-controls="solopark-mobile-menu"
                    :class="$slots.center ? 'md:hidden' : 'lg:hidden'"
                    class="nav-secondary nav-focus inline-flex shrink-0 items-center gap-2"
                    @click="showingMobileMenu = !showingMobileMenu">
                    {{ showingMobileMenu ? 'Close' : 'Menu' }}
                    <span class="menu-glyph" aria-hidden="true"></span>
                </button>
            </div>
        </div>

        <div v-show="showingMobileMenu" id="solopark-mobile-menu"
            :class="$slots.center ? 'md:hidden' : 'lg:hidden'"
            class="mobile-panel absolute inset-x-0 top-full border-y border-[#29415e] bg-[#101f38] shadow-xl shadow-slate-950/25">
            <div class="mx-auto max-w-lg px-4 pb-5 pt-2 sm:px-6">
                <ul class="divide-y divide-[#29415e]">
                    <li><a :href="route('home') + '#find-parking'" class="mobile-link nav-focus" @click="closeMenu">Find parking <span aria-hidden="true">→</span></a></li>
                    <li><a :href="route('home') + '#how-it-works'" class="mobile-link nav-focus" @click="closeMenu">How it works <span aria-hidden="true">→</span></a></li>
                    <li><Link :href="route('contact-us')" class="mobile-link nav-focus" :aria-current="route().current('contact-us') ? 'page' : undefined" @click="closeMenu">Support <span aria-hidden="true">→</span></Link></li>
                </ul>
                <Link :href="route('list-spot')" class="nav-cta nav-focus mt-3 flex w-full justify-between" @click="closeMenu">
                    List your spot <span aria-hidden="true">→</span>
                </Link>

                <div v-if="$page.props.auth?.user" class="mt-4 border-t border-[#29415e] pt-3">
                    <p class="mb-1 truncate font-bold text-white">{{ $page.props.auth.user.name }}</p>
                    <Link v-for="item in accountLinks" :key="item.routeName" :href="route(item.routeName)" class="mobile-link nav-focus" @click="closeMenu">{{ item.name }}</Link>
                    <Link :href="route('logout')" method="post" as="button" class="mobile-link nav-focus w-full" @click="closeMenu">Log out</Link>
                </div>
                <div v-else-if="canLogin || canRegister" class="mt-3 flex gap-3">
                    <Link v-if="canLogin" :href="route('login')" class="nav-secondary nav-focus flex flex-1 justify-center" @click="closeMenu">Log in</Link>
                    <Link v-if="canRegister" :href="route('register')" class="nav-secondary nav-focus flex flex-1 justify-center" @click="closeMenu">Sign up</Link>
                </div>
            </div>
        </div>
    </nav>
</template>

<style scoped>
.nav-focus:focus-visible {
    outline: 2px solid #93c5fd;
    outline-offset: 3px;
}

.nav-link,
.nav-cta,
.nav-secondary {
    border-radius: 0.65rem;
    padding: 0.6rem 0.75rem;
    font-size: 0.875rem;
    font-weight: 700;
    line-height: 1.4;
    white-space: nowrap;
    transition: background-color 150ms ease, color 150ms ease;
}

.nav-link { color: #d9e6f7; }

.nav-link:hover,
.nav-link[aria-current='page'] {
    background: #172d4a;
    color: white;
}

.nav-cta {
    align-items: center;
    gap: 0.5rem;
    background: #175bd4;
    color: white;
}

.nav-cta:hover { background: #246de7; }

.nav-secondary {
    align-items: center;
    border: 1px solid #385272;
    color: white;
}

.nav-secondary:hover { background: #1c3555; }

.menu-glyph {
    position: relative;
    width: 1rem;
    height: 0.75rem;
}

.menu-glyph::before,
.menu-glyph::after {
    position: absolute;
    inset-inline: 0;
    height: 2px;
    border-radius: 1px;
    background: currentColor;
    content: '';
}

.menu-glyph::before { top: 2px; }
.menu-glyph::after { bottom: 2px; }

button[aria-expanded='true'] .menu-glyph::before { top: 5px; transform: rotate(45deg); }
button[aria-expanded='true'] .menu-glyph::after { bottom: 5px; transform: rotate(-45deg); }

.mobile-panel {
    max-height: calc(100dvh - 72px);
    overflow-y: auto;
}

.mobile-link {
    display: flex;
    min-height: 2.75rem;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    border-radius: 0.4rem;
    color: #e4effd;
    font-size: 0.95rem;
    font-weight: 650;
}

.mobile-link:hover,
.mobile-link[aria-current='page'],
.mobile-link span { color: #93c5fd; }

@media (min-width: 768px) and (max-width: 1100px) {
    .nav-brand-compact :deep(.brand-name) { display: none; }
}
</style>
