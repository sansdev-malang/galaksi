<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Sponsor;
use App\Models\SponsorInquiry;
use App\Services\Settings\SiteSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SponsorController extends Controller
{
    public function index(Request $request, SiteSettingService $siteSettings): Response
    {
        $event = Event::where('is_active', true)->first();

        $sponsors = $event
            ? Sponsor::where('event_id', $event->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'name', 'tier_type', 'role_label', 'image_path', 'website_url'])
            : collect();

        return Inertia::render('sponsor/Index', [
            'event' => [
                'name' => $event?->name ?? 'GALAKSI 2027',
                'tagline' => $event?->tagline ?? 'Gelaran Aktualisasi Talenta, Seni dan Prestasi',
                'venue_name' => $event?->venue_name ?? 'Graha Cakrawala UM',
            ],
            'sponsors' => [
                'main' => $sponsors->where('tier_type', 'main')->values(),
                'partner' => $sponsors->where('tier_type', '!=', 'main')->values(),
            ],
            'cms' => $siteSettings->getCmsContent(),
            'submittedInquiry' => $request->session()->get('submittedInquiry'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = Event::where('is_active', true)->firstOrFail();

        $validated = $request->validate([
            'brand_name' => 'required|string|min:2|max:120',
            'pic_name' => 'required|string|min:2|max:120',
            'contact_info' => 'required|string|min:6|max:150',
            'support_type' => 'required|string|in:Sponsor Utama,Pendukung Acara,Mitra Media & Komunitas,Mitra UMKM & Booth',
            'notes' => 'nullable|string|max:1000',
        ], [
            'brand_name.required' => 'Mohon isi nama perusahaan atau brand Anda.',
            'brand_name.min' => 'Nama brand minimal 2 karakter.',
            'pic_name.required' => 'Mohon isi nama penanggung jawab (PIC).',
            'pic_name.min' => 'Nama PIC minimal 2 karakter.',
            'contact_info.required' => 'Mohon masukkan nomor telepon atau email aktif.',
            'contact_info.min' => 'Kontak minimal 6 karakter.',
        ]);

        $inquiry = SponsorInquiry::create([
            'event_id' => $event->id,
            'brand_name' => trim($validated['brand_name']),
            'pic_name' => trim($validated['pic_name']),
            'contact_info' => trim($validated['contact_info']),
            'support_type' => $validated['support_type'],
            'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
            'status' => 'new',
        ]);

        return redirect()
            ->route('sponsor.index')
            ->with('submittedInquiry', [
                'brand_name' => $inquiry->brand_name,
                'pic_name' => $inquiry->pic_name,
                'support_type' => $inquiry->support_type,
            ]);
    }
}
