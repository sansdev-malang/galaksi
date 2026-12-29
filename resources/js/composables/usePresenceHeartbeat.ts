import axios from 'axios';
import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Periodically sends lightweight presence pings while the browser tab is visible
 * and an authenticated/portal session is active.
 */
export function usePresenceHeartbeat(isEnabled: () => boolean, intervalMs = 45_000) {
    let timer: number | null = null;
    let lastPingAt = 0;

    function sendPing(force = false) {
        if (typeof window === 'undefined' || typeof document === 'undefined') return;
        if (document.visibilityState !== 'visible' || !isEnabled()) return;

        const now = Date.now();
        if (!force && now - lastPingAt < 30_000) return;

        lastPingAt = now;
        void axios
            .post('/presence/ping', {
                path: window.location.pathname,
            })
            .catch(() => {
                // Ignore transient network errors during background heartbeat
            });
    }

    function handleVisibilityChange() {
        if (document.visibilityState === 'visible') {
            sendPing(false);
        }
    }

    onMounted(() => {
        if (typeof window === 'undefined' || typeof document === 'undefined') return;
        lastPingAt = Date.now();
        timer = window.setInterval(() => sendPing(false), intervalMs);
        document.addEventListener('visibilitychange', handleVisibilityChange);
    });

    onBeforeUnmount(() => {
        if (timer !== null && typeof window !== 'undefined') {
            window.clearInterval(timer);
            timer = null;
        }
        if (typeof document !== 'undefined') {
            document.removeEventListener('visibilitychange', handleVisibilityChange);
        }
    });
}
