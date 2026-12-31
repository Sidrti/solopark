<script setup>
import logo from '../../images/logo2.jpg';
</script>

<template>
    <span class="inline-flex items-center gap-2.5" aria-hidden="true">
        <span class="grid h-12 w-12 shrink-0 place-items-center overflow-hidden rounded-full bg-[#101f38]">
            <img :src="logo" alt="" width="48" height="48" class="h-full w-full scale-[1.7] object-cover">
        </span>
        <span class="brand-name whitespace-nowrap text-2xl font-extrabold tracking-tight text-white">Solo<span class="text-sky-300">Park</span></span>
    </span>
</template>
