<script setup>
defineProps({
    percent: {type: Number, required: true},
    isComplete: {type: Boolean, default: false},
});
</script>

<template>
    <div aria-hidden="true" class="h-1.5 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-800">
        <div
            :class="isComplete ? 'bg-emerald-500' : 'bg-primary-500'"
            :style="{width: `${percent}%`}"
            class="h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none"
        />
    </div>
</template>
