<?php

namespace App\Support;

final class Pesan
{
    /** Pesan validasi berbahasa Indonesia (dipakai bersama oleh semua formulir). */
    public static function validasi(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'integer' => ':attribute harus berupa bilangan bulat.',
            'numeric' => ':attribute harus berupa angka.',
            'min' => ':attribute minimal :min.',
            'max' => ':attribute maksimal :max.',
            'unique' => ':attribute sudah dipakai.',
            'exists' => ':attribute tidak ditemukan.',
            'date' => ':attribute bukan tanggal yang valid.',
            'before_or_equal' => ':attribute tidak boleh di masa depan.',
            'array' => ':attribute tidak valid.',
            'distinct' => ':attribute terisi ganda.',
            'regex' => 'Format :attribute tidak valid.',
            'in' => ':attribute tidak valid.',
            'alpha_dash' => ':attribute hanya boleh berisi huruf, angka, garis bawah, dan strip.',
            'accepted' => 'Centang kotak konfirmasi terlebih dahulu.',
            'confirmed' => 'Konfirmasi :attribute tidak cocok.',
            'current_password' => 'Kata sandi saat ini salah.',
            'file' => ':attribute harus berupa berkas.',
            'mimes' => ':attribute harus berformat :values.',
            'uploaded' => 'Berkas gagal diunggah. Periksa batas ukuran upload di php.ini.',
        ];
    }
}
