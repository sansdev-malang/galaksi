export const SCHEDULE_FLYER_OPEN_EVENT = 'galaksi:open-schedule-flyer';

/**
 * Trigger the global Ticket Schedule & VVIP flyer modal from any page wrapped in PublicLayout.
 */
export function openScheduleFlyer(): void {
    if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent(SCHEDULE_FLYER_OPEN_EVENT));
    }
}
