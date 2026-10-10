import type { InjectionKey, Ref } from 'vue';

export interface CommandContext {
    search: Ref<string>;
    matches: (text: string) => boolean;
    /** Items register their text (and optional group) so Empty/Group can react to filtering. */
    register: (id: symbol, text: string, group?: symbol) => void;
    unregister: (id: symbol) => void;
    visibleCount: (group?: symbol) => number;
}

export const commandKey: InjectionKey<CommandContext> = Symbol('command');
export const commandGroupKey: InjectionKey<symbol> = Symbol('commandGroup');
