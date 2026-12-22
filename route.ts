import { NextResponse } from 'next/server';
import pool from '@/lib/db';

export async function GET() {
  try {
    const [rows] = await pool.query(
      'SELECT * FROM anggota_desa ORDER BY id_anggota DESC'
    );
    return NextResponse.json(rows);
  } catch (error) {
    console.error('Database error:', error);
    return NextResponse.json(
      { error: 'Gagal mengambil data anggota' },
      { status: 500 }
    );
  }
}

export async function POST(request: Request) {
  try {
    const body = await request.json();
    const {
      nomor_anggota,
      nik,
      nama_lengkap,
      jenis_kelamin,
      dusun,
      rw,
      rt,
      no_hp,
      tanggal_daftar,
      status_anggota,
    } = body;

    const [result] = await pool.query(
      `INSERT INTO anggota_desa 
       (nomor_anggota, nik, nama_lengkap, jenis_kelamin, dusun, rw, rt, no_hp, tanggal_daftar, status_anggota)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        nomor_anggota,
        nik,
        nama_lengkap,
        jenis_kelamin,
        dusun,
        rw,
        rt,
        no_hp || null,
        tanggal_daftar,
        status_anggota || 'aktif',
      ]
    );

    return NextResponse.json({ message: 'Berhasil menambah anggota', result }, { status: 201 });
  } catch (error) {
    console.error('Database error:', error);
    return NextResponse.json(
      { error: 'Gagal menambah data anggota' },
      { status: 500 }
    );
  }
}