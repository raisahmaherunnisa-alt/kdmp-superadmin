import { NextResponse } from 'next/server';
import pool from '@/lib/db';

export async function DELETE(
  _request: Request,
  { params }: { params: Promise<{ id: string }> }
) {
  try {
    const { id } = await params;
    await pool.query('DELETE FROM anggota_desa WHERE id_anggota = ?', [id]);
    return NextResponse.json({ message: 'Anggota berhasil dihapus' });
  } catch (error) {
    console.error('Database error:', error);
    return NextResponse.json(
      { error: 'Gagal menghapus anggota (mungkin masih memiliki data transaksi)' },
      { status: 500 }
    );
  }
}
