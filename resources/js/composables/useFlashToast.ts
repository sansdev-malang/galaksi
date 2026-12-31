import { watch } from 'vue';

export interface FlashPayload {
    id?: string | null;
    success?: string | null;
    error?: string | null;
}

const shownFlashIds = new Set<string>();
const shownFlashObjects = new WeakSet<object>();

/**
 * Watches Inertia flash messages and invokes `onFlash` at most once per
 * flash payload instance/ID, preventing partial reloads (`only: [...]`)
 * or history restorations from replaying stale toast notifications.
 */
export function useFlashToast(
    getFlash: () => FlashPayload | undefined | null,
    onFlash: (tone: 'success' | 'error', text: string) => void,
) {
    watch(
        getFlash,
        (flash) => {
            if (typeof window === 'undefined') return;
            if (!flash || (!flash.error && !flash.success)) return;
            if (flash.id && shownFlashIds.has(flash.id)) return;
            if (shownFlashObjects.has(flash)) return;

            if (flash.id) {
                shownFlashIds.add(flash.id);
                if (shownFlashIds.size > 50) {
                    const oldest = shownFlashIds.values().next().value;
                    if (oldest) shownFlashIds.delete(oldest);
                }
            }
            shownFlashObjects.add(flash);

            if (flash.error) {
                onFlash('error', flash.error);
            } else if (flash.success) {
                onFlash('success', flash.success);
            }
        },
        { immediate: true },
    );
}
