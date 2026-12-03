<?php

namespace App\Http\Controllers;

use App\Models\JejakAudit;
use App\Support\Teks;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $q = JejakAudit::query();
        if ($objek = $request->query('objek')) {
            $q->where('objek_tipe', $objek);
        }
        if ($aksi = trim((string) $request->query('aksi', ''))) {
            $q->where('aksi', $aksi);
        }
        if ($pengguna = trim((string) $request->query('pengguna', ''))) {
            $q->where('user_nama', 'like', '%' . Teks::likeAman($pengguna) . '%');
        }

        $log = $q->orderByDesc('id')->paginate(50)->withQueryString();
        $objek = JejakAudit::query()->select('objek_tipe')->distinct()->orderBy('objek_tipe')->pluck('objek_tipe');

        return view('audit.index', compact('log', 'objek'));
    }
}
