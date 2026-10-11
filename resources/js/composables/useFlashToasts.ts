import { usePage } from '@inertiajs/vue3';
import { onMounted, watch } from 'vue';
import { toast } from 'vue-sonner';

type Flash = { success?: string | null; error?: string | null; warning?: string | null } | undefined;

// Turns the shared Inertia `flash.success` / `flash.error` props into toasts.
// Mount once (AppLayout). Pages must not render their own flash banner.
export function useFlashToasts() {
    const page = usePage<{ flash?: Flash }>();

    const show = (flash: Flash) => {
        if (flash?.success) toast.success(flash.success);
        if (flash?.error) toast.error(flash.error);
        if (flash?.warning) toast.warning(flash.warning);
    };

    onMounted(() => {
        show(page.props.flash);
        // A new flash object arrives with each response; partial reloads keep the old one.
        watch(() => page.props.flash, show);
    });
}
