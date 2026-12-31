<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    setupUrl: String,
    invalidLink: Boolean,
    status: String,
});

const setup = useForm({ password: '', password_confirmation: '', terms: false });
const resend = useForm({ email: '' });

const completeSetup = () => setup.post(props.setupUrl, {
    onFinish: () => setup.reset('password', 'password_confirmation'),
});
</script>

<template>
    <GuestLayout>
        <Head title="Set up your SoloPark account" />
        <h1 class="mb-4 text-xl font-bold">Set up your SoloPark account</h1>

        <form v-if="setupUrl" class="space-y-4" @submit.prevent="completeSetup">
            <p class="text-sm text-gray-600">Choose a password to verify your email and finish setting up your account.</p>

            <div>
                <InputLabel for="password" value="Password" />
                <TextInput id="password" v-model="setup.password" type="password" class="mt-1 block w-full"
                    required autocomplete="new-password" />
                <InputError :message="setup.errors.password" />
            </div>

            <div>
                <InputLabel for="password_confirmation" value="Confirm password" />
                <TextInput id="password_confirmation" v-model="setup.password_confirmation" type="password"
                    class="mt-1 block w-full" required autocomplete="new-password" />
            </div>

            <div>
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <Checkbox v-model:checked="setup.terms" required />
                    <span>I agree to the <a :href="route('terms')" class="underline" target="_blank" rel="noreferrer">Terms of Service</a></span>
                </label>
                <InputError :message="setup.errors.terms" />
            </div>

            <PrimaryButton :disabled="setup.processing">Verify email and set password</PrimaryButton>
        </form>

        <form v-else class="space-y-4" @submit.prevent="resend.post(route('parking-account.resend'))">
            <p v-if="status || invalidLink" role="status" class="text-sm text-gray-700">
                {{ status || 'This setup link is invalid, expired, or already used.' }}
            </p>
            <p class="text-sm text-gray-600">Enter the email address you used to request parking to get a new setup link.</p>

            <div>
                <InputLabel for="setup-email" value="Email address" />
                <TextInput id="setup-email" v-model="resend.email" type="email" class="mt-1 block w-full"
                    required autocomplete="email" />
                <InputError :message="resend.errors.email" />
            </div>

            <PrimaryButton :disabled="resend.processing">Send setup link</PrimaryButton>
            <Link :href="route('login')" class="ml-4 text-sm underline">Sign in</Link>
        </form>
    </GuestLayout>
</template>
