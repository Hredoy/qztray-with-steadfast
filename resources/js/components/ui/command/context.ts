import type { InjectionKey, Ref } from 'vue';

export interface CommandContext {
    search: Ref<string>;
    matches: (text: string) => boolean;
}

export const commandKey: InjectionKey<CommandContext> = Symbol('command');
