<script setup>
import {Head} from '@inertiajs/vue3';

/**
 * Repeats the tags app.blade.php renders from the page's "meta" prop. Inertia removes any of them a page does not
 * declare once it loads, so every tag there needs its twin here.
 */
defineProps({
    /** Without the site name, which app.js adds. */
    title: {type: String, required: true},
    meta: {type: Object, required: true},
});
</script>

<template>
    <Head>
        <title>{{ title }}</title>
        <meta :content="meta.description" head-key="description" name="description"/>
        <link rel="canonical" :href="meta.canonical" head-key="canonical"/>
        <meta property="og:type" content="website" head-key="og:type">
        <meta property="og:url" :content="meta.canonical" head-key="og:url">
        <meta property="og:title" :content="meta.title" head-key="og:title">
        <meta property="og:description" :content="meta.description" head-key="og:description">
        <meta property="og:image" :content="meta.image" head-key="og:image">
        <meta v-if="meta.imageWidth" property="og:image:width" :content="meta.imageWidth" head-key="og:image:width">
        <meta v-if="meta.imageHeight" property="og:image:height" :content="meta.imageHeight" head-key="og:image:height">
        <meta property="og:image:alt" :content="meta.title" head-key="og:image:alt">
        <meta name="twitter:card" content="summary_large_image" head-key="twitter:card">
        <meta name="twitter:title" :content="meta.title" head-key="twitter:title">
        <meta name="twitter:description" :content="meta.description" head-key="twitter:description">
        <meta name="twitter:image" :content="meta.image" head-key="twitter:image">
    </Head>
</template>
