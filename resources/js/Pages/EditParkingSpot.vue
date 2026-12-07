<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch, onMounted } from 'vue';
import Navbar from '@/Components/Navbar.vue';

const props = defineProps({
    spot: {
        type: Object,
        required: true
    }
});

const form = useForm({
    title: props.spot.title || '',
    address: props.spot.address || '',
    city: props.spot.city || '',
    state: props.spot.state || '',
    country: props.spot.country || '',
    latitude: props.spot.latitude || null,
    longitude: props.spot.longitude || null,
    type: props.spot.parking_type || null,
    total_spaces: props.spot.total_spaces || 1,
    offer_hourly: props.spot.price_hourly !== null,
    offer_daily: props.spot.price_daily !== null,
    offer_monthly: props.spot.price_monthly !== null,
    offer_monthly_limited: props.spot.price_monthly_limited !== null && props.spot.price_monthly_limited !== undefined && props.spot.price_monthly_limited !== '',
    price: props.spot.price_hourly || '',
    price_monthly: props.spot.price_monthly || '',
    price_daily: props.spot.price_daily || '',
    price_monthly_limited: props.spot.price_monthly_limited || '',
    selectedDays: props.spot.selectedDays || [],
    availFrom: props.spot.availFrom || '',
    availTo: props.spot.availTo || '',
    is24_7: !!props.spot.is_24_7,
    additionalPoints: props.spot.additional_points || [],
    features: props.spot.features || {
        cctv: false,
        evCharging: false,
        disabledAccess: false,
    },
    photos: [],
    removePhotos: [],
    contact_number: props.spot.contact_number || '',
});

watch(() => form.is24_7, (is247) => {
    if (is247) {
        form.selectedDays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        form.availFrom = '00:00';
        form.availTo = '23:59';
    }
});

const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const newPoint = ref('');
const successSnack = ref(false);
const showDailyNoticeModal = ref(false);
const hasShownDailyNotice = ref(false);
const addressInput = ref(null);

const handleDailyPriceInput = () => {
    if (!hasShownDailyNotice.value && form.price_daily) {
        showDailyNoticeModal.value = true;
        hasShownDailyNotice.value = true;
    }
};

const suggestedMonthlyLimitedPrice = computed(() => {
    const daily = parseFloat(form.price_daily);
    if (!daily || isNaN(daily) || daily < 12) return null;
    return Math.max(45, Math.round(daily * 6.67));
});

const applySuggestedMonthlyLimitedPrice = () => {
    if (suggestedMonthlyLimitedPrice.value) {
        form.price_monthly_limited = suggestedMonthlyLimitedPrice.value.toString();
    }
};

watch(() => form.offer_monthly_limited, (enabled) => {
    if (enabled) {
        if (!form.offer_daily) {
            form.offer_daily = true;
        }
        if (!form.price_monthly_limited && suggestedMonthlyLimitedPrice.value) {
            form.price_monthly_limited = suggestedMonthlyLimitedPrice.value.toString();
        }
    }
});

const formatMobile = () => {
    const cleaned = form.contact_number.replace(/\D/g, '').substring(0, 10);
    const match = cleaned.match(/(\d{0,3})(\d{0,3})(\d{0,4})/);
    if (!match) {
        form.contact_number = '';
    } else {
        form.contact_number = !match[2] ? match[1] : '(' + match[1] + ') ' + match[2] + (match[3] ? '-' + match[3] : '');
    }
};

onMounted(() => {
    const initAutocomplete = () => {
        const autocomplete = new window.google.maps.places.Autocomplete(addressInput.value, {
            types: ['geocode'],
        });

        autocomplete.addListener('place_changed', () => {
            const place = autocomplete.getPlace();
            if (!place.geometry) return;

            form.address = place.formatted_address || place.name;
            form.latitude = place.geometry.location.lat();
            form.longitude = place.geometry.location.lng();

            form.city = '';
            form.state = '';
            form.country = '';

            if (place.address_components) {
                for (const component of place.address_components) {
                    const types = component.types;
                    if (types.includes('locality') || types.includes('postal_town')) {
                        form.city = component.long_name;
                    } else if (types.includes('administrative_area_level_1')) {
                        form.state = component.short_name;
                    } else if (types.includes('country')) {
                        form.country = component.long_name;
                    }
                }
            }
        });
    };

    if (window.google && window.google.maps && window.google.maps.places) {
        initAutocomplete();
    }
});

const toggleDay = (day) => {
    const index = form.selectedDays.indexOf(day);
    if (index === -1) {
        form.selectedDays.push(day);
    } else {
        form.selectedDays.splice(index, 1);
    }
};

const addPoint = (e) => {
    e?.preventDefault();
    if (newPoint.value.trim()) {
        form.additionalPoints.push(newPoint.value.trim());
        newPoint.value = '';
    }
};

const removePoint = (index) => {
    form.additionalPoints.splice(index, 1);
};

const handleFileUpload = (event) => {
    let files = [];
    for (let i = 0; i < event.target.files.length; i++) {
        files.push(event.target.files[i]);
    }
    form.photos = files;
};

const removeExistingPhoto = (id) => {
    if (!form.removePhotos.includes(id)) {
        form.removePhotos.push(id);
    }
};

const updateListing = () => {
    if (!form.offer_hourly) form.price = null;
    if (!form.offer_daily) form.price_daily = null;
    if (!form.offer_monthly) form.price_monthly = null;
    if (!form.offer_monthly_limited) form.price_monthly_limited = null;

    // Laravel bug with PATCH and multipart form data, using POST with _method=PATCH or just POST for update
    form.post(route('spots.update', props.spot.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            successSnack.value = true;
            setTimeout(() => {
                successSnack.value = false;
            }, 3000);
        },
    });
};
</script>

<template>
    <Head :title="'Edit ' + form.title" />

    <div class="min-h-screen bg-[#f8f9fa] font-sans text-gray-900 pb-20 relative">
        <Navbar :is-sticky="true" />

        <main class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
            <div class="mb-10">
                <Link :href="route('spots.my-listings')" class="inline-flex items-center text-sm font-bold text-gray-400 hover:text-[#1866ed] transition mb-6">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    Back to My Listings
                </Link>
                <h1 class="text-3xl sm:text-[2.5rem] font-extrabold tracking-tight text-gray-900 leading-tight">
                    Edit Listing</h1>
            </div>

            <form @submit.prevent="updateListing" class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 sm:p-10">
                
                <div class="mb-4">
                    <h2 class="text-[19px] font-bold text-gray-900 mb-6">General Information</h2>

                    <div class="mb-6">
                        <label class="block text-[14px] font-bold text-gray-900 mb-2">Listing Title</label>
                        <input type="text" v-model="form.title" class="block w-full rounded-lg border-gray-300 shadow-sm focus:border-[#1866ed] focus:ring-[#1866ed] sm:text-[15px] h-[52px]" required />
                    </div>

                    <div class="mb-6">
                        <label class="block text-[14px] font-bold text-gray-900 mb-2">Spot Address</label>
                        <input type="text" ref="addressInput" v-model="form.address" class="block w-full rounded-lg border-gray-300 shadow-sm focus:border-[#1866ed] focus:ring-[#1866ed] sm:text-[15px] h-[52px]" required />
                    </div>

                    <div class="mb-6">
                        <label class="block text-[14px] font-bold text-gray-900 mb-2">Host Phone Number</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <span class="text-gray-500 sm:text-[15px]">+1</span>
                                <div class="h-5 w-px bg-gray-300 mx-2"></div>
                            </div>
                            <input type="tel" v-model="form.contact_number" @input="formatMobile" :class="[
                                'pl-[52px] block w-full rounded-lg shadow-sm sm:text-[15px] h-[52px] placeholder-gray-400',
                                form.errors.contact_number ? 'border-red-300 focus:border-red-500 focus:ring-red-500' : 'border-gray-300 focus:border-[#1866ed] focus:ring-[#1866ed]'
                            ]" placeholder="(555) 000-0000" required />
                        </div>
                        <p v-if="form.errors.contact_number" class="mt-2 text-sm text-red-600 font-medium">{{ form.errors.contact_number }}</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-6">
                        <div>
                            <label class="block text-[14px] font-bold text-gray-900 mb-2">Parking Type</label>
                            <select v-model="form.type" class="block w-full rounded-lg border-gray-300 shadow-sm focus:border-[#1866ed] focus:ring-[#1866ed] sm:text-[15px] h-[52px]" required>
                                <option>Garage</option>
                                <option>Driveway</option>
                                <option>Uncovered Lot</option>
                                <option>Covered Lot</option>
                                <option>Backyard</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[14px] font-bold text-gray-900 mb-2">Total Spaces Available</label>
                            <input type="number" v-model="form.total_spaces" min="1" max="100" step="1"
                                class="block w-full rounded-lg border-gray-300 shadow-sm focus:border-[#1866ed] focus:ring-[#1866ed] sm:text-[15px] h-[52px]"
                                placeholder="1" required />
                            <p class="mt-1 text-xs text-gray-500">Number of vehicles this spot can accommodate simultaneously.</p>
                            <p v-if="form.errors.total_spaces" class="mt-1 text-xs text-red-600 font-medium">{{ form.errors.total_spaces }}</p>
                        </div>
                    </div>

                    <p v-if="form.errors.price" class="mt-2 text-sm text-red-600 font-medium">{{ form.errors.price }}</p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-2">
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="block text-[14px] font-bold text-gray-900">Price hourly (CA$)</label>
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="checkbox" v-model="form.offer_hourly" class="sr-only peer" />
                                    <div class="relative w-9 h-5 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-[#1866ed]"></div>
                                    <span class="ms-2 text-[12px] font-medium text-gray-500">Enable</span>
                                </label>
                            </div>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <span class="text-gray-500 sm:text-[15px]">$</span>
                                </div>
                                <input type="number" v-model="form.price" step="0.01" min="4" :disabled="!form.offer_hourly" class="pl-8 block w-full rounded-lg border-gray-300 shadow-sm focus:border-[#1866ed] focus:ring-[#1866ed] sm:text-[15px] h-[52px] disabled:bg-gray-100 disabled:text-gray-400" placeholder="4" :required="form.offer_hourly" />
                            </div>
                            <p class="text-[12px] text-gray-500 mt-1.5 font-medium">
                                Min CA$ 4.00
                            </p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <div class="flex items-center gap-1.5">
                                    <label class="block text-[14px] font-bold text-gray-900">Price daily (CA$)</label>
                                    <button type="button" @click="showDailyNoticeModal = true" class="text-gray-400 hover:text-[#1866ed] transition-colors" title="Daily parking info">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    </button>
                                </div>
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="checkbox" v-model="form.offer_daily" class="sr-only peer" />
                                    <div class="relative w-9 h-5 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-[#1866ed]"></div>
                                    <span class="ms-2 text-[12px] font-medium text-gray-500">Enable</span>
                                </label>
                            </div>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <span class="text-gray-500 sm:text-[15px]">$</span>
                                </div>
                                <input type="number" v-model="form.price_daily" @input="handleDailyPriceInput" step="0.01" min="12" :disabled="!form.offer_daily" class="pl-8 block w-full rounded-lg border-gray-300 shadow-sm focus:border-[#1866ed] focus:ring-[#1866ed] sm:text-[15px] h-[52px] disabled:bg-gray-100 disabled:text-gray-400" placeholder="12" :required="form.offer_daily" />
                            </div>
                            <p class="text-[12px] text-gray-500 mt-1.5 flex items-center gap-1 font-medium">
                                <span class="text-[#1866ed] font-semibold">ℹ️ Up to 12 hrs.</span> (Min CA$ 12.00)
                            </p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="block text-[14px] font-bold text-gray-900 leading-tight">Monthly Limited-Hours Parking (CA$)</label>
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="checkbox" v-model="form.offer_monthly_limited" aria-label="Monthly Limited-Hours Parking" class="sr-only peer" />
                                    <div class="relative w-9 h-5 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-[#1866ed]"></div>
                                    <span class="ms-2 text-[12px] font-medium text-gray-500">{{ form.offer_monthly_limited ? 'Disable' : 'Enable' }}</span>
                                </label>
                            </div>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <span class="text-gray-500 sm:text-[15px]">$</span>
                                </div>
                                <input type="number" v-model="form.price_monthly_limited" aria-label="Monthly Limited-Hours Parking price in Canadian dollars" step="0.01" min="45" :disabled="!form.offer_monthly_limited" class="pl-8 block w-full rounded-lg border-gray-300 shadow-sm focus:border-[#1866ed] focus:ring-[#1866ed] sm:text-[15px] h-[52px] disabled:bg-gray-100 disabled:text-gray-400" placeholder="100.00" :required="form.offer_monthly_limited" />
                            </div>
                            <p class="text-[12px] text-gray-500 mt-1.5 font-medium flex items-center gap-1.5 flex-wrap">
                                <span>Minimum CA$45</span>
                                <span class="text-gray-300">|</span>
                                <button v-if="suggestedMonthlyLimitedPrice" type="button" @click="applySuggestedMonthlyLimitedPrice" class="text-[#1866ed] hover:underline font-semibold cursor-pointer text-left" title="Click to apply suggested price">
                                    Suggested price based on daily rate (CA$ {{ suggestedMonthlyLimitedPrice }}.00)
                                </button>
                                <span v-else class="text-gray-500">Suggested price based on daily rate</span>
                            </p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="block text-[14px] font-bold text-gray-900">Price monthly (CA$)</label>
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="checkbox" v-model="form.offer_monthly" class="sr-only peer" />
                                    <div class="relative w-9 h-5 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-[#1866ed]"></div>
                                    <span class="ms-2 text-[12px] font-medium text-gray-500">Enable</span>
                                </label>
                            </div>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <span class="text-gray-500 sm:text-[15px]">$</span>
                                </div>
                                <input type="number" v-model="form.price_monthly" step="0.01" min="50" :disabled="!form.offer_monthly" class="pl-8 block w-full rounded-lg border-gray-300 shadow-sm focus:border-[#1866ed] focus:ring-[#1866ed] sm:text-[15px] h-[52px] disabled:bg-gray-100 disabled:text-gray-400" placeholder="50" :required="form.offer_monthly" />
                            </div>
                            <p class="text-[12px] text-gray-500 mt-1.5 font-medium">
                                Min CA$ 50.00
                            </p>
                        </div>
                    </div>
                </div>

                <hr class="border-gray-200 my-10">

                <div class="mb-4">
                    <h2 class="text-[19px] font-bold text-gray-900 mb-6">Time Availability</h2>
                    <div class="mb-6">
                        <label class="block text-[14px] font-bold text-gray-900 mb-3">Available Days</label>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="day in days" :key="day" type="button" @click="toggleDay(day)" :class="[
                                form.selectedDays.includes(day) ? 'bg-[#1866ed] border-[#1866ed] text-white' : 'bg-white border-gray-300 text-gray-700 hover:bg-gray-50',
                                'border rounded-full px-5 py-2 text-[14px] font-bold transition-colors'
                            ]">{{ day }}</button>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-4">
                        <div>
                            <label class="block text-[13px] font-medium text-gray-700 mb-1.5">Available From</label>
                            <input type="time" v-model="form.availFrom" :disabled="form.is24_7" class="block w-full rounded-lg border-gray-300 h-[52px] disabled:bg-gray-100" />
                        </div>
                        <div>
                            <label class="block text-[13px] font-medium text-gray-700 mb-1.5">Available To</label>
                            <input type="time" v-model="form.availTo" :disabled="form.is24_7" class="block w-full rounded-lg border-gray-300 h-[52px] disabled:bg-gray-100" />
                        </div>
                    </div>
                    <div class="flex items-center">
                        <input id="24-7" type="checkbox" v-model="form.is24_7" class="h-5 w-5 text-[#1866ed] border-gray-300 rounded">
                        <label for="24-7" class="ml-2.5 block text-[15px] font-medium text-gray-900">Available 24/7</label>
                    </div>
                </div>

                <hr class="border-gray-200 my-10">

                <div>
                    <h2 class="text-[19px] font-bold text-gray-900 mb-6">Features & Rules</h2>
                    <div class="mb-6">
                        <div class="flex">
                            <input type="text" v-model="newPoint" @keydown.enter.prevent="addPoint" class="block w-full rounded-l-lg border-gray-300 h-[52px]" placeholder="Add a detail..." />
                            <button type="button" @click="addPoint" class="bg-[#1866ed] text-white px-6 font-bold rounded-r-lg">Add</button>
                        </div>
                    </div>
                    <ul class="space-y-3 mb-8">
                        <li v-for="(point, index) in form.additionalPoints" :key="index" class="flex items-center justify-between bg-gray-50 p-3 rounded-lg border border-gray-200">
                            <span class="text-sm font-medium">{{ point }}</span>
                            <button type="button" @click="removePoint(index)" class="text-red-500 hover:text-red-700">Remove</button>
                        </li>
                    </ul>

                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 mb-6">
                        <label class="flex items-center">
                            <input type="checkbox" v-model="form.features.cctv" class="h-5 w-5 text-[#1866ed] rounded">
                            <span class="ml-2 text-sm font-medium text-gray-700">CCTV</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" v-model="form.features.evCharging" class="h-5 w-5 text-[#1866ed] rounded">
                            <span class="ml-2 text-sm font-medium text-gray-700">EV Charging</span>
                        </label>
                        <label class="flex items-center">
                            <input type="checkbox" v-model="form.features.disabledAccess" class="h-5 w-5 text-[#1866ed] rounded">
                            <span class="ml-2 text-sm font-medium text-gray-700">Disabled Access</span>
                        </label>
                    </div>
                </div>

                <hr class="border-gray-200 my-10">

                <div class="mb-10">
                    <label class="block text-[14px] font-bold text-gray-900 mb-4">Photos</label>
                    
                    <!-- Existing Photos -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                        <div v-for="photo in spot.photos" :key="photo.id" class="relative group aspect-square rounded-xl overflow-hidden border border-gray-200" v-show="!form.removePhotos.includes(photo.id)">
                            <img :src="photo.url" class="w-full h-full object-cover" />
                            <button type="button" @click="removeExistingPhoto(photo.id)" class="absolute top-2 right-2 p-1.5 bg-red-500 text-white rounded-full opacity-0 group-hover:opacity-100 transition shadow-lg">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="flex justify-center px-6 pt-5 pb-6 border-2 border-gray-300 border-dashed rounded-xl hover:bg-gray-50 transition cursor-pointer relative">
                        <div class="text-center">
                            <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48"><path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                            <p class="mt-1 text-sm text-[#1866ed] font-bold">Add more photos</p>
                            <input type="file" @change="handleFileUpload" class="absolute inset-0 opacity-0 cursor-pointer" multiple />
                        </div>
                    </div>
                </div>

                <div class="pt-4 space-y-4">
                    <button type="submit" :disabled="form.processing" class="w-full py-4 bg-[#1866ed] text-white rounded-[10px] text-lg font-bold hover:bg-blue-700 transition disabled:opacity-50">
                        {{ form.processing ? 'Updating...' : 'Update Listing' }}
                    </button>
                    <Link :href="route('spots.my-listings')" class="block w-full py-3 text-center font-bold text-gray-500 hover:text-gray-900 transition">Cancel</Link>
                </div>
            </form>
        </main>

        <!-- Daily Parking Notice Pop-up Modal -->
        <transition
            enter-active-class="ease-out duration-300 transition"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="ease-in duration-200 transition"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="showDailyNoticeModal" class="fixed inset-0 z-50 overflow-y-auto bg-gray-900/50 backdrop-blur-sm flex items-center justify-center p-4">
                <transition
                    enter-active-class="ease-out duration-300 transition transform"
                    enter-from-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    enter-to-class="opacity-100 translate-y-0 sm:scale-100"
                    leave-active-class="ease-in duration-200 transition transform"
                    leave-from-class="opacity-100 translate-y-0 sm:scale-100"
                    leave-to-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                >
                    <div class="bg-white rounded-[24px] max-w-md w-full p-8 shadow-2xl border border-gray-100 text-center relative">
                        <!-- Info Icon -->
                        <div class="bg-blue-50 text-[#1866ed] w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-6 shadow-sm">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        
                        <!-- Header / Notification -->
                        <h3 class="text-[22px] font-extrabold text-gray-900 mb-3 tracking-tight">
                            Daily Parking Covers 12 Hours
                        </h3>
                        
                        <!-- Details Body -->
                        <p class="text-[15px] text-gray-600 leading-relaxed mb-6 px-2 font-medium">
                            Daily parking goes for <strong>12 hours</strong>. If a driver parks beyond 12 hours (e.g. 12½ or 13 hours), each additional hour will be automatically billed based on your daily rate ($D / 12 per extra hour).
                        </p>
                        
                        <div class="bg-blue-50/60 rounded-xl p-3.5 mb-6 text-xs text-[#1866ed] font-semibold text-center border border-blue-100">
                            Minimum daily price is CA$ 12.00
                        </div>
                        
                        <!-- CTA button -->
                        <button 
                            type="button"
                            @click="showDailyNoticeModal = false"
                            class="w-full bg-[#1866ed] hover:bg-blue-700 text-white font-extrabold py-3.5 px-6 rounded-[12px] shadow-lg shadow-blue-100 hover:shadow-blue-200 transition-all duration-150 text-[15px]"
                        >
                            Understood
                        </button>
                    </div>
                </transition>
            </div>
        </transition>
    </div>
</template>
