import type { InjectionKey } from 'vue';

export const formItemKey: InjectionKey<{ id: string; error: () => string | undefined }> = Symbol('formItem');
