import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';

/** POST a server action; success and error flashes are toasted by AppLayout. */
export function usePost() {
    const busy = ref(false);
    function post(url: string, data: Record<string, any> = {}, onSuccess?: () => void) {
        busy.value = true;
        router.post(url, data, {
            preserveScroll: true,
            onSuccess,
            onError: (errors) => toast.error(Object.values(errors)[0]),
            onFinish: () => (busy.value = false),
        });
    }
    return { busy, post };
}

export const field = 'bg-background focus-visible:ring-ring min-h-11 w-full rounded-md border px-3 text-base outline-none focus-visible:ring-2 sm:text-sm';
