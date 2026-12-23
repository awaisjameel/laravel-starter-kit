<script setup lang="ts">
    const theme = appTheme

    interface Props {
        size?: 'sm' | 'md' | 'lg' | 'xl'
        color?: 'primary' | 'inverse' | 'muted'
    }

    withDefaults(defineProps<Props>(), {
        size: 'md',
        color: 'primary'
    })
</script>

<template>
    <IconLucideLoaderCircle
        :class="['animate-spin', theme.feedback.spinnerSize[size], theme.feedback.spinnerColor[color]]"
        aria-label="Loading"
        role="status"
    />
</template>
