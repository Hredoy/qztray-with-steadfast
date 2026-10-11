import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export function useLocale() {
    const page = usePage<{
        locale: string;
        availableLocales: Record<string, string>;
    }>();
    const locale = computed(() => page.props.locale);
    const availableLocales = computed(() => page.props.availableLocales);
    const intlTag = computed(() => (locale.value === 'bn' ? 'bn-BD' : 'en-BD'));

    // Symbol always leads the amount (sign first), in every locale.
    const money = (n: number | string) => {
        const v = Number(n);
        const body = new Intl.NumberFormat(intlTag.value, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(Math.abs(v));

        return `${v < 0 ? '-' : ''}৳${body}`;
    };
    const number = (n: number) =>
        new Intl.NumberFormat(intlTag.value).format(n);
    const date = (d: string | Date) =>
        new Intl.DateTimeFormat(intlTag.value, { dateStyle: 'medium' }).format(
            new Date(d),
        );

    function setLocale(l: string) {
        router.post(
            '/locale',
            { locale: l },
            { preserveScroll: true, preserveState: true },
        );
    }

    return { locale, availableLocales, money, number, date, setLocale };
}
