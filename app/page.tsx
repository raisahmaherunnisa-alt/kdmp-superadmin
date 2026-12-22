'use client';

import { useEffect, useState } from 'react';

interface Anggota {
  id_anggota: number;
  nomor_anggota: string;
  nik: string;
  nama_lengkap: string;
  jenis_kelamin: string;
  dusun: string;
  rw: string;
  rt: string;
  no_hp: string | null;
  tanggal_daftar: string;
  status_anggota: string;
}

export default function Home() {
  const [anggota, setAnggota] = useState<Anggota[]>([]);
  const [loading, setLoading] = useState(true);
  const [form, setForm] = useState({
    nomor_anggota: '',
    nik: '',
    nama_lengkap: '',
    jenis_kelamin: 'L',
    dusun: '',
    rw: 'RW 01',
    rt: 'RT 01',
    no_hp: '',
   tanggal_daftar: '',
    status_anggota: 'aktif',
  });

  const fetchAnggota = async () => {
    setLoading(true);
    try {
      const res = await fetch('/api/anggota');
      const data = await res.json();
      if (Array.isArray(data)) {
        setAnggota(data);
      }
    } catch (err) {
      console.error(err);
    } finally {
      setLoading(false);
    }
  };

 useEffect(() => {
  setForm((prev) => ({
    ...prev,
    tanggal_daftar: new Date().toISOString().split('T')[0],
  }));
  fetchAnggota();
}, []);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const res = await fetch('/api/anggota', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(form),
    });
    if (res.ok) {
      setForm({
        nomor_anggota: '',
        nik: '',
        nama_lengkap: '',
        jenis_kelamin: 'L',
        dusun: '',
        rw: 'RW 01',
        rt: 'RT 01',
        no_hp: '',
        tanggal_daftar: new Date().toISOString().split('T')[0],
        status_anggota: 'aktif',
      });
      fetchAnggota();
    } else {
      alert('Gagal menambah anggota. Pastikan Nomor Anggota dan NIK belum dipakai.');
    }
  };

  const handleDelete = async (id: number) => {
    if (!confirm('Yakin ingin menghapus anggota ini?')) return;
    const res = await fetch(`/api/anggota/${id}`, { method: 'DELETE' });
    if (res.ok) {
      fetchAnggota();
    } else {
      alert('Gagal menghapus anggota (kemungkinan terhubung dengan transaksi/pinjaman).');
    }
  };

  return (
    <main className="min-h-screen bg-slate-50 p-6 md:p-10 text-slate-800">
      <div className="max-w-6xl mx-auto space-y-8">
        <header className="bg-white p-6 rounded-xl shadow-sm border border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-slate-900">
              Superadmin Koperasi Desa Merah Putih (KDMP)
            </h1>
            <p className="text-slate-500 text-sm mt-1">
              Manajemen Data Anggota Desa &bull; Terhubung ke TiDB Cloud
            </p>
          </div>
          <div className="bg-emerald-50 text-emerald-700 px-4 py-2 rounded-lg text-sm font-semibold border border-emerald-200">
            Total Anggota: {anggota.length}
          </div>
        </header>

        <section className="bg-white p-6 rounded-xl shadow-sm border border-slate-200">
          <h2 className="text-lg font-semibold mb-4">Tambah Anggota Baru</h2>
          <form onSubmit={handleSubmit} className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <input
              type="text"
              placeholder="Nomor Anggota (cth: KDMP-113)"
              required
              className="border border-slate-300 rounded-lg px-3 py-2 text-sm"
              value={form.nomor_anggota}
              onChange={(e) => setForm({ ...form, nomor_anggota: e.target.value })}
            />
            <input
              type="text"
              placeholder="NIK (16 digit)"
              required
              maxLength={16}
              className="border border-slate-300 rounded-lg px-3 py-2 text-sm"
              value={form.nik}
              onChange={(e) => setForm({ ...form, nik: e.target.value })}
            />
            <input
              type="text"
              placeholder="Nama Lengkap"
              required
              className="border border-slate-300 rounded-lg px-3 py-2 text-sm"
              value={form.nama_lengkap}
              onChange={(e) => setForm({ ...form, nama_lengkap: e.target.value })}
            />
            <select
              className="border border-slate-300 rounded-lg px-3 py-2 text-sm"
              value={form.jenis_kelamin}
              onChange={(e) => setForm({ ...form, jenis_kelamin: e.target.value })}
            >
              <option value="L">Laki-laki (L)</option>
              <option value="P">Perempuan (P)</option>
            </select>
            <input
              type="text"
              placeholder="Dusun (cth: Dusun Melati)"
              required
              className="border border-slate-300 rounded-lg px-3 py-2 text-sm"
              value={form.dusun}
              onChange={(e) => setForm({ ...form, dusun: e.target.value })}
            />
            <div className="flex gap-2">
              <input
                type="text"
                placeholder="RW"
                required
                className="border border-slate-300 rounded-lg px-3 py-2 text-sm w-1/2"
                value={form.rw}
                onChange={(e) => setForm({ ...form, rw: e.target.value })}
              />
              <input
                type="text"
                placeholder="RT"
                required
                className="border border-slate-300 rounded-lg px-3 py-2 text-sm w-1/2"
                value={form.rt}
                onChange={(e) => setForm({ ...form, rt: e.target.value })}
              />
            </div>
            <input
              type="text"
              placeholder="No. HP (opsional)"
              className="border border-slate-300 rounded-lg px-3 py-2 text-sm"
              value={form.no_hp}
              onChange={(e) => setForm({ ...form, no_hp: e.target.value })}
            />
            <input
              type="date"
              required
              className="border border-slate-300 rounded-lg px-3 py-2 text-sm"
              value={form.tanggal_daftar}
              onChange={(e) => setForm({ ...form, tanggal_daftar: e.target.value })}
            />
            <button
              type="submit"
              className="bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg px-4 py-2 text-sm transition"
            >
              + Simpan Anggota
            </button>
          </form>
        </section>

        <section className="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
          <div className="p-6 border-b border-slate-200">
            <h2 className="text-lg font-semibold">Daftar Anggota Desa</h2>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-100 text-slate-600 uppercase text-xs">
                <tr>
                  <th className="px-4 py-3">No. Anggota</th>
                  <th className="px-4 py-3">NIK</th>
                  <th className="px-4 py-3">Nama Lengkap</th>
                  <th className="px-4 py-3">L/P</th>
                  <th className="px-4 py-3">Wilayah</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-200">
                {loading ? (
                  <tr>
                    <td colSpan={7} className="px-4 py-8 text-center text-slate-400">
                      Memuat data dari TiDB Cloud...
                    </td>
                  </tr>
                ) : anggota.length === 0 ? (
                  <tr>
                    <td colSpan={7} className="px-4 py-8 text-center text-slate-400">
                      Belum ada data anggota.
                    </td>
                  </tr>
                ) : (
                  anggota.map((item) => (
                    <tr key={item.id_anggota} className="hover:bg-slate-50">
                      <td className="px-4 py-3 font-medium">{item.nomor_anggota}</td>
                      <td className="px-4 py-3 text-slate-500">{item.nik}</td>
                      <td className="px-4 py-3 font-medium text-slate-900">{item.nama_lengkap}</td>
                      <td className="px-4 py-3">{item.jenis_kelamin}</td>
                      <td className="px-4 py-3">
                        {item.dusun}, {item.rw}/{item.rt}
                      </td>
                      <td className="px-4 py-3">
                        <span
                          className={`px-2 py-1 rounded-full text-xs font-medium ${
                            item.status_anggota === 'aktif'
                              ? 'bg-emerald-100 text-emerald-700'
                              : 'bg-slate-200 text-slate-600'
                          }`}
                        >
                          {item.status_anggota}
                        </span>
                      </td>
                      <td className="px-4 py-3 text-right">
                        <button
                          onClick={() => handleDelete(item.id_anggota)}
                          className="text-red-600 hover:text-red-800 text-xs font-medium"
                        >
                          Hapus
                        </button>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </main>
  );
}
