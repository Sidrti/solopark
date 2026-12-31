<script setup>
import { onMounted, onUnmounted, ref } from 'vue';

const scene = ref(null);
const motion = ref('parked');
let observer;

onMounted(() => {
    if (!window.IntersectionObserver || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    motion.value = 'waiting';
    observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;

        motion.value = 'parking';
        observer.disconnect();
    }, { threshold: 0.6 });
    observer.observe(scene.value);
});

onUnmounted(() => observer?.disconnect());
</script>

<template>
    <div ref="scene" aria-hidden="true" :data-motion="motion" class="parking-scene">
        <div class="house-roof"></div>
        <div class="driveway"></div>
        <div class="road"></div>
        <div class="parking-bay"></div>
        <div class="car">
            <div class="car-roof"></div>
        </div>
    </div>
</template>

<style scoped>
.parking-scene {
    --parking-duration: 3.8s;
    position: relative;
    aspect-ratio: 16 / 10;
    overflow: hidden;
    isolation: isolate;
    border: 2px solid rgb(255 255 255 / 82%);
    border-radius: 0.9rem;
    background:
        radial-gradient(ellipse at 91% 20%, #bddcd0 0 7%, transparent 7.5%),
        radial-gradient(ellipse at 87% 34%, #cde8de 0 11%, transparent 11.5%),
        #e6f2eb;
    box-shadow: 0 10px 25px rgb(10 25 49 / 28%);
}

.house-roof {
    position: absolute;
    inset: 8% 55% 48% 8%;
    border-radius: 5px;
    background: linear-gradient(168deg, #4d6c8b 49%, #345473 50%);
    box-shadow: 2px 4px 0 rgb(33 62 86 / 18%);
}

.driveway {
    position: absolute;
    inset: 0 22% 30% 54%;
    border-inline: 1px solid #a5b4c0;
    background: repeating-linear-gradient(0deg, #c7d1d9 0 11px, #bcc8d2 11px 12px);
}

.road {
    position: absolute;
    inset: 65% 0 0;
    border-top: 2px solid #a7b9c9;
    background: #3b526c;
}

.road::after {
    position: absolute;
    inset: auto 0 19%;
    height: 1px;
    background: repeating-linear-gradient(90deg, #a6bed5 0 12px, transparent 12px 22px);
    content: '';
}

.parking-bay {
    position: absolute;
    inset: 9% 24% 55% 56%;
    border: 2px solid #f2fbff;
    border-radius: 4px;
    background: #a8d9cd;
    box-shadow: 0 0 0 2px rgb(103 214 177 / 36%);
}

.car {
    position: absolute;
    top: 27%;
    left: 66%;
    width: 8%;
    height: 28%;
    border: 1px solid #1557aa;
    border-radius: 37% 37% 29% 29% / 21% 21% 15% 15%;
    background:
        radial-gradient(ellipse at 23% 11%, #d9efff 0 10%, transparent 12%),
        radial-gradient(ellipse at 77% 11%, #d9efff 0 10%, transparent 12%),
        linear-gradient(90deg, #1b5caa, #428def 36% 68%, #144b95);
    box-shadow: 1px 3px 4px rgb(8 25 48 / 34%);
    transform: translate(-50%, -50%);
}

.car-roof {
    position: absolute;
    inset: 23% 15% 20%;
    border-radius: 24%;
    background: linear-gradient(180deg, #173c63 25%, #5598ef 26% 75%, #173c63 76%);
}

@media (prefers-reduced-motion: no-preference) {
    [data-motion='waiting'] .car {
        top: 82%;
        left: 10%;
        transform: translate(-50%, -50%) rotate(90deg);
    }

    [data-motion='waiting'] .parking-bay {
        background: transparent;
        box-shadow: none;
    }

    [data-motion='parking'] .car {
        animation: drive-to-bay var(--parking-duration) both;
    }

    [data-motion='parking'] .parking-bay {
        animation: confirm-bay var(--parking-duration) both;
    }
}

@keyframes drive-to-bay {
    0%, 7% { top: 82%; left: 10%; transform: translate(-50%, -50%) rotate(90deg); }
    39% { top: 82%; left: 46%; transform: translate(-50%, -50%) rotate(90deg); }
    49% { top: 77%; left: 55%; transform: translate(-50%, -50%) rotate(66deg); }
    58% { top: 67%; left: 62%; transform: translate(-50%, -50%) rotate(36deg); }
    70% { top: 50%; left: 66%; transform: translate(-50%, -50%) rotate(0); }
    92%, 100% { top: 27%; left: 66%; transform: translate(-50%, -50%) rotate(0); }
}

@keyframes confirm-bay {
    0%, 89% { background: transparent; box-shadow: none; }
    94% { background: #c7fff0; box-shadow: 0 0 0 4px rgb(103 214 177 / 42%); }
    100% { background: #a8d9cd; box-shadow: 0 0 0 2px rgb(103 214 177 / 36%); }
}
</style>
