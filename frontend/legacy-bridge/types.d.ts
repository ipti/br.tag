/// <reference types="jquery" />

// Tipos que só a ponte legada usa: plugins do Bootstrap 2 e do jQuery UI que o `common.js` chama e que
// `frontend/types/plugins.d.ts` não descreve, e os globais que a ponte devolve ao legado.

interface BridgeSortableOptions {
    placeholder?: string;
    items?: string;
    handle?: string;
    forcePlaceholderSize?: boolean;
    helper?: (event: Event, ui: JQuery) => JQuery;
    start?: (this: HTMLElement, event: Event, ui: { placeholder: JQuery }) => void;
    stop?: () => void;
}

interface JQuery<TElement = HTMLElement> {
    popover(options?: Record<string, unknown> | 'show' | 'hide' | 'toggle' | 'destroy'): this;
    sortable(options?: BridgeSortableOptions): this;
}

interface Window {
    /** Estado do menu lateral (`var isOpen` do common.js). */
    isOpen?: boolean;
    /** Rolagem do tema AdminKIT; não é definida em lugar nenhum do TAG hoje (o `common.js` testa `typeof`). */
    mainYScroller?: { disable?: () => void; enable?: () => void };
}
