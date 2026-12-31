<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted, watch, computed } from 'vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import Navbar from '@/Components/Navbar.vue';
import Footer from '@/Components/Footer.vue';
import ParkingArrivalAnimation from '@/Components/ParkingArrivalAnimation.vue';
import arrivalPhoto from '../../images/parking-arrival.webp';
import hostPhoto from '../../images/host-driveway.webp';
import { addCalendarDays, formatCalendarDate, localCalendarDate } from '@/Utils/calendarDates';

defineProps({
    canLogin: {
        type: Boolean,
    },
    canRegister: {
        type: Boolean,
    },
});

const location = ref('');
const searchLat = ref(null);
const searchLng = ref(null);
const startTime = ref('');
const endTime = ref('');
const addressInput = ref(null);

const mapsKey = import.meta.env.VITE_GOOGLE_MAPS_API_KEY;
const addressSearchUnavailable = ref(!mapsKey);
let autocompleteListener;
let disposeMaps = () => {};

onMounted(() => {
    if (addressSearchUnavailable.value) return;

    const previousAuthFailure = window.gm_authFailure;
    const showBrowseFallback = () => {
        addressSearchUnavailable.value = true;
        location.value = '';
        searchLat.value = null;
        searchLng.value = null;
        autocompleteListener?.remove();
    };
    const handleAuthFailure = () => {
        showBrowseFallback();
        previousAuthFailure?.();
    };
    window.gm_authFailure = handleAuthFailure;

    const initAutocomplete = () => {
        if (addressSearchUnavailable.value || !addressInput.value) return;
        const Autocomplete = window.google?.maps?.places?.Autocomplete;
        if (!Autocomplete) {
            showBrowseFallback();
            return;
        }

        const autocomplete = new Autocomplete(addressInput.value, { types: ['geocode'] });
        autocomplete.setFields(['formatted_address', 'name', 'geometry']);
        autocompleteListener = autocomplete.addListener('place_changed', () => {
            const place = autocomplete.getPlace();
            location.value = place.formatted_address || place.name || location.value;
            searchLat.value = place.geometry?.location?.lat() ?? null;
            searchLng.value = place.geometry?.location?.lng() ?? null;
        });

        navigator.geolocation?.getCurrentPosition(({ coords }) => {
            if (!addressInput.value || addressSearchUnavailable.value || location.value) return;
            const { latitude: lat, longitude: lng } = coords;
            const geocoder = new window.google.maps.Geocoder();
            geocoder.geocode({ location: { lat, lng } }, (results, status) => {
                if (status !== 'OK' || !results?.[0] || location.value || addressSearchUnavailable.value || !addressInput.value) return;
                searchLat.value = lat;
                searchLng.value = lng;
                location.value = results[0].formatted_address;
            });
        }, () => {});
    };

    let script = document.querySelector('script[src*="maps.googleapis.com/maps/api/js"]');
    if (window.google?.maps?.places?.Autocomplete) {
        initAutocomplete();
    } else {
        const needsScript = !script;
        if (needsScript) {
            script = document.createElement('script');
            script.src = `https://maps.googleapis.com/maps/api/js?key=${mapsKey}&libraries=places`;
            script.async = true;
        }
        script.addEventListener('load', initAutocomplete, { once: true });
        script.addEventListener('error', showBrowseFallback, { once: true });
        if (needsScript) document.head.appendChild(script);
    }

    disposeMaps = () => {
        autocompleteListener?.remove();
        script?.removeEventListener('load', initAutocomplete);
        script?.removeEventListener('error', showBrowseFallback);
        if (window.gm_authFailure === handleAuthFailure) window.gm_authFailure = previousAuthFailure;
    };
});

onUnmounted(() => disposeMaps());

const clearSearchCoordinates = () => {
    searchLat.value = null;
    searchLng.value = null;
};

// Initialize times
const initTimes = () => {
    const now = new Date();
    now.setMinutes(0, 0, 0);
    now.setHours(now.getHours() + 1);

    const pad = (num) => num.toString().padStart(2, '0');

    // Format YYYY-MM-DDTHH:mm
    const formatDt = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;

    startTime.value = formatDt(now);

    const later = new Date(now.getTime() + 3 * 60 * 60 * 1000);
    endTime.value = formatDt(later);
};

initTimes();

const activeTab = ref('one-time');
const recurringDays = ref([]);
const today = new Date().toISOString().split('T')[0];
const startDate = ref(today);
const endDate = ref(new Date(new Date().getTime() + 7 * 24 * 60 * 60 * 1000).toISOString().split('T')[0]);
const recurringStartTime = ref('09:00');
const recurringEndTime = ref('17:00');

const monthlyStartDate = ref(localCalendarDate());
const monthlyDuration = ref(30);
const monthlyEndDate = computed(() => monthlyStartDate.value
    ? addCalendarDays(monthlyStartDate.value, monthlyDuration.value)
    : '');

watch(monthlyStartDate, () => {
    monthlyDuration.value = 30;
});

const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

const toggleDay = (day) => {
    if (recurringDays.value.includes(day)) {
        recurringDays.value = recurringDays.value.filter(d => d !== day);
    } else {
        recurringDays.value.push(day);
    }
};

const searchButtonText = computed(() => {
    if (activeTab.value === 'one-time') return 'Find hourly parking';
    if (activeTab.value === 'recurring') return 'Find daily parking';
    return 'Find monthly parking';
});

const handleSearch = () => {
    const params = {
        location: location.value,
        lat: searchLat.value,
        lng: searchLng.value,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
        type: activeTab.value
    };

    if (activeTab.value === 'one-time') {
        const startDt = new Date(startTime.value);
        const endDt = new Date(endTime.value);
        const diffMins = (endDt - startDt) / (1000 * 60);
        if (diffMins < 60) {
            alert('Please select a time range of at least 1 hour.');
            return;
        }
        params.start = startTime.value;
        params.end = endTime.value;
    } else if (activeTab.value === 'recurring') {
        if (recurringDays.value.length < 1) {
            alert('Please select at least 1 day for a daily booking.');
            return;
        }

        const [sHour, sMin] = recurringStartTime.value.split(':').map(Number);
        const [eHour, eMin] = recurringEndTime.value.split(':').map(Number);
        let diffMins = (eHour * 60 + eMin) - (sHour * 60 + sMin);
        if (diffMins <= 0) {
            diffMins += 24 * 60;
        }
        
        if (diffMins < 60) {
            alert('Please select a time range of at least 1 hour.');
            return;
        }

        if (diffMins > 1440) {
            alert('Each daily parking session can last up to 24 hours.');
            return;
        }

        params.startDate = startDate.value;
        params.endDate = endDate.value;
        params.startTime = recurringStartTime.value;
        params.endTime = recurringEndTime.value;
        params.days = recurringDays.value.join(',');
    } else {
        if (!monthlyEndDate.value) {
            alert('Please select a monthly start date.');
            return;
        }
        params.startDate = monthlyStartDate.value;
        params.endDate = monthlyEndDate.value;
    }

    router.get('/search', params);
};

const parkingTypes = [
    { value: 'one-time', label: 'Hourly' },
    { value: 'recurring', label: 'Daily' },
    { value: 'monthly', label: 'Monthly' },
];

const parkingOptions = [
    { value: 'one-time', title: 'Hourly parking', tone: 'bg-[#edf5ff]', detail: 'For appointments, events, and short visits. Pick the date and the exact hours you need.', action: 'Search hourly parking' },
    { value: 'recurring', title: 'Daily parking', tone: 'bg-[#eaf7f4]', detail: 'For commutes and repeated trips. Choose a date range, the days you’ll park, and your hours each day.', action: 'Search daily parking' },
    { value: 'monthly', title: 'Monthly parking', tone: 'bg-[#f5f1ff]', detail: 'For a longer stay or a regular spot near home or work. Start on your preferred date and book in 30-day blocks.', action: 'Search monthly parking' },
];

const bookingBenefits = [
    { title: 'Upfront pricing', detail: 'See fees and taxes before you submit a request.' },
    { title: 'Host-confirmed bookings', detail: 'The host checks that your spot is available.' },
    { title: 'Secure card payments', detail: 'Stripe processes your payment after host confirmation.' },
];

const bookingSteps = [
    { title: 'Search near your destination', detail: 'Enter where you’re going and when you need parking.' },
    { title: 'Compare your options', detail: 'Check prices, locations, and amenities before choosing a spot.' },
    { title: 'Request your spot', detail: 'Authorize a card hold. Once the host confirms and payment is complete, we’ll email you and show the exact address in My Bookings.' },
];

const parkingQuestions = [
    { question: 'When will I be charged?', answer: 'We place a temporary hold when you request a booking. Your card is charged after the host confirms. If the request is cancelled, declined, or expires, we release the hold.' },
    { question: 'Can I cancel my booking request?', answer: 'You can cancel a pending request in My Bookings. For changes or cancellations after confirmation, contact SoloPark.' },
    { question: 'Where do I find the address?', answer: 'Open My Bookings after the host confirms and payment is complete to see the exact address and directions.' },
    { question: 'What if my reserved spot is unavailable when I arrive?', answer: 'Contact SoloPark as soon as you can so we can review your booking. You can also search for another spot nearby.' },
];

</script>

<template>
    <Head title="Toronto Parking">
        <meta head-key="description" name="description" content="Find hourly, daily, and monthly parking in Toronto. Compare local parking spots and request a reservation through SoloPark." />
    </Head>

    <div class="min-h-screen bg-white font-sans text-[#111c31] selection:bg-blue-600 selection:text-white">
        <Navbar :can-login="canLogin" :can-register="canRegister" />

        <main>
            <section id="find-parking" aria-labelledby="landing-title" class="hero scroll-mt-20 overflow-hidden">
                <div class="mx-auto grid max-w-7xl items-start gap-9 px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-[1fr_0.96fr] lg:gap-14 lg:px-8 lg:py-16">
                    <div class="lg:pr-4">
                        <p class="city-label mb-4"><span aria-hidden="true"></span> Toronto, Ontario</p>
                        <h1 id="landing-title" class="hero-title">Find your spot<br class="hidden sm:block"> in the city.</h1>
                        <p class="mt-4 max-w-md text-base leading-7 text-slate-300 sm:text-lg">
                            Find hourly, daily, and monthly parking from local hosts. Compare prices and request a spot before you go.
                        </p>

                        <div class="mt-7 rounded-2xl border border-white/70 bg-white p-4 text-[#111c31] shadow-xl shadow-slate-950/20 sm:p-5">
                            <div role="group" aria-label="Parking type" class="mb-4 grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1">
                                <button v-for="option in parkingTypes" :key="option.value" type="button"
                                    :aria-pressed="activeTab === option.value"
                                    :class="activeTab === option.value ? 'bg-white text-blue-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                                    class="rounded-lg px-2 py-2.5 text-sm font-bold transition focus-visible:outline-blue-600"
                                    @click="activeTab = option.value">
                                    {{ option.label }}
                                </button>
                            </div>

                            <form @submit.prevent="handleSearch" class="space-y-3">
                                <!-- Location Input -->
                                <div v-if="!addressSearchUnavailable" class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                        </svg>
                                    </div>
                                    <input id="location" aria-label="Destination" ref="addressInput" type="text"
                                        class="pl-10 block w-full border-slate-200 rounded-lg py-3 focus:ring-[#1866ed] focus:border-[#1866ed] placeholder-gray-500 "
                                        v-model="location" placeholder="Where are you going?" @input="clearSearchCoordinates" />
                                </div>
                                <p v-else role="status" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700">
                                    Address suggestions are unavailable. You can still browse parking for your dates.
                                </p>
                                <!-- One-Time Search Fields -->
                                <div v-if="activeTab === 'one-time'"
                                    class="grid grid-cols-1 divide-y divide-slate-200 border border-slate-200 min-[420px]:grid-cols-2 min-[420px]:divide-x min-[420px]:divide-y-0 rounded-lg overflow-hidden relative bg-white">
                                    <div
                                        class="min-w-0 p-3 hover:bg-gray-50 transition cursor-pointer relative">
                                        <label for="start-time"
                                            class="block text-xs font-semibold text-slate-700 mb-1 flex items-center cursor-pointer">
                                            <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                                </path>
                                            </svg>
                                            Start time
                                        </label>
                                        <input required type="datetime-local" id="start-time" v-model="startTime"
                                            class="block w-full text-sm font-medium text-gray-900 bg-transparent border-0 p-0 focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-blue-600 focus:ring-0 cursor-pointer" />
                                    </div>
                                    <div class="min-w-0 p-3 hover:bg-gray-50 transition cursor-pointer relative">
                                        <label for="end-time"
                                            class="block text-xs font-semibold text-slate-700 mb-1 flex items-center cursor-pointer">
                                            End time
                                        </label>
                                        <div class="flex items-center justify-between">
                                            <input required type="datetime-local" id="end-time" v-model="endTime"
                                                class="block w-full text-sm font-medium text-gray-900 bg-transparent border-0 p-0 focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-blue-600 focus:ring-0 cursor-pointer" />
                                        </div>
                                    </div>
                                </div>
                                <!-- Recurring Search Fields -->
                                <div v-else-if="activeTab === 'recurring'" class="space-y-3">

                                    <div class="grid grid-cols-2 gap-3">
                                        <div class="p-3 border border-slate-200 rounded-lg bg-white">
                                            <label for="daily-start-date" class="block text-xs font-semibold text-slate-700 mb-1">Start date</label>
                                            <input required type="date" id="daily-start-date" v-model="startDate"
                                                class="block w-full text-sm font-medium border-0 p-0 focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-blue-600 focus:ring-0" />
                                        </div>
                                        <div class="p-3 border border-slate-200 rounded-lg bg-white">
                                            <label for="daily-end-date" class="block text-xs font-semibold text-slate-700 mb-1">End date</label>
                                            <input required type="date" id="daily-end-date" v-model="endDate"
                                                class="block w-full text-sm font-medium border-0 p-0 focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-blue-600 focus:ring-0" />
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-2 gap-3">
                                        <div class="p-3 border border-slate-200 rounded-lg bg-white">
                                            <label for="daily-start-time" class="block text-xs font-semibold text-slate-700 mb-1">Daily start time</label>
                                            <input required type="time" id="daily-start-time" v-model="recurringStartTime"
                                                class="block w-full text-sm font-medium border-0 p-0 focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-blue-600 focus:ring-0" />
                                        </div>
                                        <div class="p-3 border border-slate-200 rounded-lg bg-white">
                                            <label for="daily-end-time" class="block text-xs font-semibold text-slate-700 mb-1">Daily end time</label>
                                            <input required type="time" id="daily-end-time" v-model="recurringEndTime"
                                                class="block w-full text-sm font-medium border-0 p-0 focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-blue-600 focus:ring-0" />
                                            <p class="text-[11px] text-gray-500 mt-1">Daily rates typically cover 12 hours. Extra hours may cost more.</p>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Days of the week</label>
                                        <p class="text-[11px] text-gray-500 mb-2 leading-tight">Choose which days you need parking during your selected date range.</p>
                                        <div class="flex flex-wrap gap-2">
                                            <button v-for="day in days" :key="day" type="button" :aria-pressed="recurringDays.includes(day)" @click="toggleDay(day)" :class="[
                                                'px-3 py-1.5 rounded-full text-xs font-bold transition-all border',
                                                recurringDays.includes(day)
                                                    ? 'bg-[#1866ed] text-white border-[#1866ed]'
                                                    : 'bg-white text-gray-500 border-gray-200 hover:border-slate-200'
                                            ]">
                                                {{ day }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <!-- Monthly Search Fields -->
                                <div v-else class="space-y-3">
                                    <div
                                        class="grid grid-cols-1 border border-slate-200 rounded-lg overflow-hidden bg-white divide-y divide-gray-200">
                                        <div class="p-3 hover:bg-gray-50 transition">
                                            <label for="monthly-start-date" class="block text-xs font-semibold text-slate-700 mb-1">Start date</label>
                                            <input required type="date" id="monthly-start-date" v-model="monthlyStartDate"
                                                class="block w-full text-sm font-medium border-0 p-0 focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-blue-600 focus:ring-0 cursor-pointer" />
                                        </div>
                                        <div class="p-3 bg-blue-50/30 flex items-center justify-between">
                                            <div>
                                                <label
                                                    class="block text-xs font-semibold text-[#1866ed] mb-1 uppercase tracking-wider">Duration
                                                    (Multiples of 30 days)</label>
                                                <div v-if="monthlyEndDate" class="text-[15px] font-bold text-gray-900">
                                                    Ending on: {{ formatCalendarDate(monthlyEndDate) }}
                                                    <span class="text-xs font-medium text-gray-500 ml-2">({{ monthlyDuration }} days)</span>
                                                </div>
                                            </div>
                                            <div class="flex gap-2">
                                                <button type="button" aria-label="Remove 30 days" :disabled="monthlyDuration === 30" @click="monthlyDuration -= 30"
                                                    class="w-8 h-8 flex items-center justify-center rounded-lg bg-white border border-gray-200 text-gray-600 hover:border-[#1866ed] hover:text-[#1866ed] transition disabled:opacity-40">−</button>
                                                <button type="button" aria-label="Add 30 days" @click="monthlyDuration += 30"
                                                    class="w-8 h-8 flex items-center justify-center rounded-lg bg-white border border-gray-200 text-gray-600 hover:border-[#1866ed] hover:text-[#1866ed] transition">+</button>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="text-[11px] text-gray-500 italic px-1">Monthly bookings are set in 30-day blocks.</p>
                                </div>
                                <!-- Find Button -->
                                <div class="pt-2">
                                    <PrimaryButton type="submit"
                                        class="w-full !rounded-xl !bg-[#1558d6] !py-3.5 text-base hover:!bg-blue-800">
                                        {{ searchButtonText }}
                                    </PrimaryButton>
                                </div>
                            </form>

                        </div>
                    </div>

                    <figure class="hero-photo relative isolate overflow-hidden rounded-2xl bg-[#183755]">
                        <img src="https://images.unsplash.com/photo-1517090504586-fde19ea6066f?q=85&amp;w=1500&amp;auto=format&amp;fit=crop"
                            alt="Toronto skyline and CN Tower seen through trees" fetchpriority="high"
                            class="absolute inset-0 h-full w-full object-cover">
                        <figcaption class="absolute inset-x-0 bottom-0 z-10 flex items-end justify-end gap-4 px-5 pb-5 text-white sm:px-7 sm:pb-7">
                            <Link :href="route('parking-requests.create')" class="rounded-lg border border-white/40 bg-slate-950/60 px-3 py-2 text-sm font-semibold transition hover:bg-slate-950">
                                Can’t find a spot? <span aria-hidden="true">→</span>
                            </Link>
                        </figcaption>
                    </figure>
                </div>
            </section>

            <div class="section-transition section-transition--hero" aria-hidden="true"></div>

            <section aria-label="What to expect when you book" class="border-b border-slate-200 bg-[#f3f7fc]">
                <div class="mx-auto grid max-w-7xl divide-y divide-slate-200 px-4 sm:grid-cols-3 sm:divide-x sm:divide-y-0 sm:px-6 lg:px-8">
                    <div v-for="benefit in bookingBenefits" :key="benefit.title" class="flex items-start gap-3 py-5 sm:px-4 lg:px-6">
                        <span aria-hidden="true" class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-blue-100 font-bold text-blue-800">✓</span>
                        <div>
                            <h2 class="text-sm font-bold">{{ benefit.title }}</h2>
                            <p class="mt-0.5 text-sm leading-5 text-slate-600">{{ benefit.detail }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section id="parking-options" aria-labelledby="options-title" class="scroll-mt-20 bg-[#f7f9fd]">
                <div class="mx-auto max-w-7xl px-4 pb-10 pt-14 sm:px-6 sm:pb-14 sm:pt-20 lg:px-8">
                    <h2 id="options-title" class="section-title">Parking for the time you need</h2>
                    <div class="mt-8 grid gap-4 md:grid-cols-3">
                        <article v-for="option in parkingOptions" :key="option.value"
                            :class="option.tone" class="flex flex-col items-start rounded-2xl border border-slate-200 p-6 lg:p-8">
                            <h3 class="text-xl font-bold tracking-tight">{{ option.title }}</h3>
                            <p class="mb-5 mt-2 text-sm leading-6 text-slate-600 sm:text-base">{{ option.detail }}</p>
                            <a href="#find-parking" @click="activeTab = option.value"
                                class="mt-auto inline-flex items-center gap-3 rounded-sm text-sm font-bold text-blue-700 hover:text-blue-900 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4">
                                {{ option.action }} <span aria-hidden="true">→</span>
                            </a>
                        </article>
                    </div>
                </div>
            </section>

            <div class="section-bays mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" aria-hidden="true">
                <span></span>
            </div>

            <section id="how-it-works" aria-labelledby="steps-title" class="scroll-mt-20">
                <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
                    <h2 id="steps-title" class="section-title">How SoloPark works</h2>
                    <ol class="mt-8 grid gap-x-8 gap-y-6 md:grid-cols-3">
                        <li v-for="(step, index) in bookingSteps" :key="step.title" class="border-t-2 border-blue-200 pt-5">
                            <span class="text-sm font-bold text-blue-700">Step {{ index + 1 }}</span>
                            <h3 class="mt-2 text-xl font-bold tracking-tight">{{ step.title }}</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600 sm:text-base">{{ step.detail }}</p>
                        </li>
                    </ol>
                </div>
            </section>

            <div class="section-transition section-transition--arrival" aria-hidden="true"></div>

            <section aria-labelledby="arrival-title" class="bg-[#0b1c35] text-white">
                <div class="mx-auto grid max-w-7xl items-center gap-8 px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-[1fr_0.86fr] lg:gap-16 lg:px-8">
                    <img :src="arrivalPhoto" alt="A driver walking away from a parked car" width="1536" height="1024" loading="lazy" decoding="async"
                        class="section-photo w-full rounded-2xl bg-[#233a58] object-cover">
                    <div>
                        <h2 id="arrival-title" class="section-title">Before you arrive</h2>
                        <p class="mt-3 max-w-md leading-7 text-blue-100">Once your booking is confirmed, open My Bookings for the details you’ll need on the day.</p>
                        <dl class="mt-5 divide-y divide-white/15 border-y border-white/15">
                            <div class="py-3">
                                <dt class="font-bold text-white">Check your parking times</dt>
                                <dd class="mt-1 text-sm leading-6 text-slate-300">Confirm when you can enter and when your session ends. For daily bookings, check the schedule for each booked day.</dd>
                            </div>
                            <div class="py-3">
                                <dt class="font-bold text-white">Open directions</dt>
                                <dd class="mt-1 text-sm leading-6 text-slate-300">Your confirmed booking shows the exact address and a link to directions.</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </section>


            <section aria-labelledby="host-title" class="mx-auto max-w-7xl px-4 pt-14 sm:px-6 sm:pt-20 lg:px-8">
                <div class="grid overflow-hidden rounded-2xl bg-[#eaf2ff] lg:grid-cols-[0.9fr_1.1fr]">
                    <div class="flex flex-col items-start justify-center p-6 sm:p-10 lg:p-12">
                        <h2 id="host-title" class="section-title max-w-sm">Have a parking spot to share?</h2>
                        <p class="mt-3 max-w-md leading-7 text-slate-700">List your driveway, garage, or parking space on SoloPark. Set your price and availability, then review booking requests as they come in.</p>
                        <Link :href="route('list-spot')" class="mt-6 inline-flex items-center gap-5 rounded-xl bg-[#1558d6] px-5 py-3.5 text-sm font-bold text-white transition hover:bg-blue-800">
                            List your spot <span aria-hidden="true">→</span>
                        </Link>
                    </div>
                    <div class="relative">
                        <img :src="hostPhoto" alt="A private driveway in front of a brick home" width="1536" height="1024" loading="lazy" decoding="async"
                            class="section-photo h-full w-full bg-[#cfdded] object-cover">
                        <div class="pointer-events-none absolute bottom-3 left-3 w-[55%] max-w-[17rem] sm:bottom-5 sm:left-5">
                            <ParkingArrivalAnimation />
                        </div>
                    </div>
                </div>
            </section>


            <section aria-labelledby="faq-title" class="mx-auto grid max-w-7xl gap-7 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-[0.72fr_1fr] lg:gap-16 lg:px-8">
                <div>
                    <h2 id="faq-title" class="section-title">Parking questions?</h2>
                    <p class="mt-3 text-slate-600">If you need a hand, <Link :href="route('contact-us')" class="font-semibold text-blue-700 underline underline-offset-4">contact SoloPark</Link>.</p>
                </div>
                <div class="divide-y divide-slate-200 border-y border-slate-200">
                    <details v-for="item in parkingQuestions" :key="item.question" class="group">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-5 py-4 text-left font-bold marker:hidden">
                            {{ item.question }}
                            <span aria-hidden="true" class="shrink-0 text-xl font-normal text-blue-700 group-open:hidden">+</span>
                            <span aria-hidden="true" class="hidden shrink-0 text-xl font-normal text-blue-700 group-open:inline">−</span>
                        </summary>
                        <p class="pb-4 pr-6 text-sm leading-6 text-slate-700">{{ item.answer }}</p>
                    </details>
                </div>
            </section>
            <section aria-labelledby="request-title" class="px-4 pb-14 sm:px-6 sm:pb-20 lg:px-8">
                <div class="mx-auto grid max-w-7xl items-center gap-5 rounded-2xl border border-slate-200 bg-[#f7f9fd] p-6 sm:p-9 md:grid-cols-[1fr_auto]">
                    <div>
                        <h2 id="request-title" class="text-2xl font-extrabold tracking-tight sm:text-3xl">Can’t find parking nearby?</h2>
                        <p class="mt-2 max-w-xl leading-7 text-slate-700">Tell us where and when you need parking. We’ll try to find a suitable host. You can send a request without paying or booking.</p>
                    </div>
                    <Link :href="route('parking-requests.create')"
                        class="inline-flex w-fit items-center gap-4 rounded-xl border border-blue-700 px-5 py-3 text-sm font-bold text-blue-800 transition hover:bg-blue-100">
                        Tell us what you need <span aria-hidden="true">→</span>
                    </Link>
                </div>
            </section>
        </main>

        <Footer />
    </div>
</template>

<style scoped>
.hero {
    background: radial-gradient(ellipse at 70% 0%, #18457b 0%, transparent 60%), #0a1931;
}

.section-transition {
    position: relative;
    height: clamp(1.75rem, 4vw, 3.5rem);
    background: var(--section-below);
}

.section-transition::before,
.section-transition::after {
    position: absolute;
    inset: 0;
    content: '';
}

.section-transition::before {
    background: var(--section-above);
    clip-path: polygon(0 0, 100% 0, 100% var(--edge-right), 0 var(--edge-left));
}

.section-transition::after {
    background: repeating-linear-gradient(90deg, rgb(181 216 255 / 50%) 0 1rem, transparent 1rem 1.75rem);
    clip-path: polygon(0 var(--line-left), 100% var(--line-right), 100% calc(var(--line-right) + 2px), 0 calc(var(--line-left) + 2px));
}

.section-transition--hero {
    --section-above: #0a1931;
    --section-below: #f3f7fc;
    --edge-left: 100%;
    --edge-right: 42%;
    --line-left: 70%;
    --line-right: 12%;
}

.section-transition--arrival {
    --section-above: white;
    --section-below: #0b1c35;
    --edge-left: 0%;
    --edge-right: 60%;
    --line-left: 24%;
    --line-right: 84%;
}

.section-bays {
    display: flex;
    align-items: center;
    gap: 1rem;
}

.section-bays::before,
.section-bays::after {
    flex: 1;
    height: 1px;
    background: #cedef4;
    content: '';
}

.section-bays span {
    width: 3.75rem;
    height: 1rem;
    border-right: 2px solid #9ab9e9;
    border-bottom: 2px solid #9ab9e9;
    background: repeating-linear-gradient(90deg, #9ab9e9 0 2px, transparent 2px 33.333%);
    transform: skewX(-24deg);
}

.city-label {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    color: #b5d8ff;
    font-size: 0.875rem;
    font-weight: 700;
}

.city-label span {
    background-color: #7acbf0;
    border-radius: 50%;
    width: 0.5rem;
    height: 0.5rem;
}

.hero-title {
    color: #fff;
    font-size: clamp(2.65rem, 5.4vw, 5rem);
    font-weight: 800;
    letter-spacing: -0.065em;
    line-height: 0.99;
}

.hero-photo {
    aspect-ratio: 4 / 3;
}

.hero-photo::after {
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, transparent 55%, rgb(5 18 41 / 78%));
    content: '';
}

.section-photo {
    aspect-ratio: 3 / 2;
}

.section-title {
    font-size: clamp(1.85rem, 3.4vw, 2.8rem);
    line-height: 1.1;
    font-weight: 800;
    letter-spacing: -0.045em;
}

summary::-webkit-details-marker {
    display: none;
}

@media (min-width: 1024px) {
    .hero-photo {
        aspect-ratio: 1 / 1.03;
    }
}
</style>
