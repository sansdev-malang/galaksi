import { check, group, sleep } from 'k6';
import http from 'k6/http';
import { Rate, Trend } from 'k6/metrics';

const BASE_URL = (__ENV.BASE_URL || 'https://galaksi.saans.sch.id').replace(/\/+$/, '');
const PROFILE = (__ENV.PROFILE || 'baseline').toLowerCase();
const PORTAL_TOKEN = (__ENV.PORTAL_TOKEN || '').trim();

const seatMapDuration = new Trend('galaksi_seat_map_duration', true);
const pageErrorRate = new Rate('galaksi_page_error_rate');

const PROFILES = {
    // 5 user serentak untuk memastikan target hidup dan respon normal
    smoke: {
        stages: [
            { duration: '15s', target: 5 },
            { duration: '15s', target: 5 },
            { duration: '5s', target: 0 },
        ],
    },
    // 50 user serentak (trafik harian normal)
    baseline: {
        stages: [
            { duration: '30s', target: 50 },
            { duration: '1m', target: 50 },
            { duration: '15s', target: 0 },
        ],
    },
    // Simulasi ratusan wali murid membuka serentak (hingga 250 user serentak)
    peak: {
        stages: [
            { duration: '30s', target: 100 },
            { duration: '1m', target: 250 },
            { duration: '1m', target: 250 },
            { duration: '30s', target: 0 },
        ],
    },
};

const selectedProfile = PROFILES[PROFILE] || PROFILES.baseline;

export const options = {
    stages: selectedProfile.stages,
    thresholds: {
        http_req_failed: ['rate<0.02'],
        galaksi_page_error_rate: ['rate<0.02'],
        http_req_duration: ['p(95)<2000'],
        galaksi_seat_map_duration: ['p(95)<1000'],
    },
    userAgent: 'GALAKSI-k6-LoadTest/1.0',
};

function recordOk(res, checkResult) {
    pageErrorRate.add(res.status >= 400 || !checkResult);
}

export default function () {
    const htmlParams = {
        headers: {
            Accept: 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        },
        tags: { page: 'html' },
    };

    group('01_Landing_Beranda', () => {
        const res = http.get(`${BASE_URL}/`, htmlParams);
        const ok = check(res, {
            'landing status 200': (r) => r.status === 200,
            'landing has app root': (r) => Boolean(r.body && r.body.includes('id="app"')),
        });
        recordOk(res, ok);
    });

    sleep(1 + Math.random() * 1.5);

    group('02_ETicket_Dan_SeatMap', () => {
        const res = http.get(`${BASE_URL}/e-ticket`, htmlParams);
        const okPage = check(res, {
            'e-ticket status 200': (r) => r.status === 200,
        });
        recordOk(res, okPage);

        // Simulasi pengunjung memuat & menyegarkan peta kursi auditorium
        const seatRes = http.get(`${BASE_URL}/tickets/seats`, {
            headers: { Accept: 'application/json' },
            tags: { endpoint: 'seats_json' },
        });
        seatMapDuration.add(seatRes.timings.duration);

        const okSeats = check(seatRes, {
            'seats json status 200': (r) => r.status === 200,
            'seats payload valid': (r) => {
                try {
                    const data = r.json();
                    return Array.isArray(data.vip1Rows) && Array.isArray(data.vip2Rows);
                } catch {
                    return false;
                }
            },
        });
        recordOk(seatRes, okSeats);
    });

    sleep(1.5 + Math.random() * 2);

    group('03_Bazar_Dan_Informasi', () => {
        const bazarRes = http.get(`${BASE_URL}/bazar`, htmlParams);
        const okBazar = check(bazarRes, {
            'bazar status 200': (r) => r.status === 200,
        });
        recordOk(bazarRes, okBazar);

        const infoRes = http.get(`${BASE_URL}/informasi`, htmlParams);
        const okInfo = check(infoRes, {
            'informasi status 200': (r) => r.status === 200,
        });
        recordOk(infoRes, okInfo);
    });

    if (PORTAL_TOKEN && __VU % 2 === 0) {
        sleep(1);
        group('04_Portal_Pembeli', () => {
            const portalRes = http.get(`${BASE_URL}/my/${PORTAL_TOKEN}`, htmlParams);
            const okPortal = check(portalRes, {
                'portal status 200': (r) => r.status === 200,
            });
            recordOk(portalRes, okPortal);
        });
    }

    sleep(1 + Math.random() * 2);
}
