<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    listing: String,
    status: String,
    canRespond: Boolean,
    deadline: String,
    spaces: Number,
    periods: Array,
    responseUrl: String,
});

const form = useForm({ decision: '' });
const respond = (decision) => {
    form.decision = decision;
    form.post(props.responseUrl);
};
</script>

<template>
    <Head title="Respond to a parking request - SoloPark" />
    <main class="min-h-screen bg-gray-50 px-4 py-12">
        <section class="mx-auto max-w-xl rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
            <p class="mb-4 text-lg font-extrabold text-[#1866ed]">SoloPark</p>
            <h1 class="text-2xl font-bold text-gray-900">{{ canRespond ? 'Is your parking spot available?' : 'Parking request status' }}</h1>
            <p v-if="listing" class="mt-2 text-gray-600">{{ listing }}<template v-if="spaces"> · {{ spaces }} {{ spaces === 1 ? 'space' : 'spaces' }}</template></p>

            <div v-if="canRespond" class="mt-6 space-y-4">
                <p class="text-sm text-gray-700">Confirm only if you can provide parking for every time shown. Respond by {{ deadline }}.</p>
                <ul class="max-h-56 divide-y overflow-y-auto rounded-lg bg-gray-50 px-4 text-sm text-gray-800">
                    <li v-for="period in periods" :key="period.start" class="py-3">{{ period.start }} to {{ period.end }}</li>
                </ul>
                <div class="flex flex-wrap gap-3">
                    <button type="button" :disabled="form.processing" class="rounded-lg bg-[#1866ed] px-4 py-3 font-bold text-white disabled:opacity-60" @click="respond('yes')">Yes, available</button>
                    <button type="button" :disabled="form.processing" class="rounded-lg border border-gray-300 px-4 py-3 font-bold text-gray-900 disabled:opacity-60" @click="respond('no')">No, unavailable</button>
                </div>
                <p v-if="form.errors.decision" class="text-sm text-red-700" role="alert">{{ form.errors.decision }}</p>
            </div>

            <p v-else class="mt-5 text-gray-700" role="status">
                <template v-if="status === 'confirmed'">Availability confirmed. The driver has been charged and the reservation is ready.</template>
                <template v-else-if="status === 'capture_pending'">Your confirmation was received. We’re completing the driver’s payment.</template>
                <template v-else-if="status === 'release_pending'">We’re releasing the driver’s card hold.</template>
                <template v-else-if="status === 'cancelled'">The request was cancelled and the driver’s card hold was released.</template>
                <template v-else>This response link has expired. Use the latest link if SoloPark sends you a new one.</template>
            </p>
        </section>
    </main>
</template>
