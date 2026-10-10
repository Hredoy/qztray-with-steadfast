import { ref } from 'vue';

const open = ref(false);

export function useCommandPalette() {
    return {
        open,
        show: () => (open.value = true),
        toggle: () => (open.value = !open.value),
    };
}
