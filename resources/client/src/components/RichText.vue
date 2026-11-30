<script setup lang="ts">
import { computed } from "vue";
import { sanitizeRichText } from "@/utils/richText";
const props = defineProps<{ html?: unknown }>();
const safe = computed(() => sanitizeRichText(props.html));
</script>
<template><div class="ui-richtext" v-html="safe" /></template>
