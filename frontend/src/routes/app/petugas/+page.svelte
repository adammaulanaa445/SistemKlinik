<script>
	import { page } from '$app/state';
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';
	import { requireRole } from '$lib/auth.svelte.js';

	const visitId = page.params.visitId;

	let queue = $state(null);
	let history = $state([]);
	let medicines = $state([]);
	let loading = $state(true);
	let error = $state('');
	let working = $state(false);

	let form = $state({
		examination_result: '',
		diagnosis: '',
		treatment: '',
		notes: '',
		decision: 'selesai',
		rujukan_poli: '',
		rujukan_rs: '',
		alasan: ''
	});
	let resepItems = $state([]);

	onMount(async () => {
		if (!requireRole('dokter')) return;
		try {
			await loadQueue();
			if (queue) {
				const [h, m] = await Promise.all([
					api.get(`/patients/${queue.visit.patient_id}/medical-records`),
					api.get('/medicines')
				]);
				history = h.data;
				medicines = m.data;
			}
		} finally {
			loading = false;
		}
	});

	async function loadQueue() {
		const res = await api.get('/queues/today');
		queue = res.data.find((q) => String(q.visit_id) === String(visitId)) ?? null;
	}

	async function mulaiPeriksa() {
		error = '';
		working = true;
		try {
			await api.patch(`/queues/${queue.id}/start`, {});
			await loadQueue();
		} catch (err) {
			error = err.message || 'Gagal memulai pemeriksaan';
		} finally {
			working = false;
		}
	}

	function tambahObat() {
		resepItems = [...resepItems, { medicine_id: medicines[0]?.id, quantity: 1, dosage: '' }];
	}

	function hapusObat(i) {
		resepItems = resepItems.filter((_, idx) => idx !== i);
	}

	async function simpan(e) {
		e.preventDefault();
		error = '';
		working = true;

		try {
			const referralData = form.alasan ? {
				doctor_id: queue?.visit?.patient?.doctor_id ?? 0,
				patient_id: queue?.visit?.patient_id ?? 0,
				source_poli_id: queue?.visit?.polyclinic?.id ?? null,
				destination_poli_id: form.rujukan_poli ? form.rujukan_poli === 'penyakit_dalam' ? 1 : form.rujukan_poli === 'anak' ? 2 : form.rujukan_poli === 'bedah' ? 3 : 4 : null,
				reason: form.alasan,
				notes: form.rujukan_rs ? 'Saran RS: ' + form.rujukan_rs : undefined
			} : undefined;

			await api.post('/medical-records', {
				visit_id: visitId,
				examination_result: form.examination_result,
				diagnosis: form.diagnosis,
				treatment: form.treatment,
				notes: form.notes,
				prescription_items: resepItems.length ? resepItems : undefined,
				...(referralData ? { referral: referralData } : {})
			});
			goto('/app/dokter');
		} catch (err) {
			error = err.message || 'Gagal menyimpan';
		} finally {
			working = false;
		}
	}
</script>

<h1 class="mb-6 text-xl font-bold text-gray-800">Pemeriksaan Pasien</h1>

{#if loading}
	<p class="text-sm text-gray-500">Memuat...</p>
{:else if !queue}
	<p class="text-sm text-gray-500">Antrian tidak ditemukan atau bukan milik Anda.</p>
{:else}
	<div class="max-w-2xl space-y-4">
		<div class="rounded-xl border bg-white p-5 shadow-sm">
			<p class="font-medium text-gray-800">{queue.queue_number} &middot; {queue.visit.patient.user.name}</p>
			<p class="mt-1 text-sm text-gray-500">Keluhan: {queue.visit.complaint}</p>
		</div>

		<!-- Kartu 1: Profil Pasien -->
		<div class="rounded-xl border bg-white p-5 shadow-sm">
			<h2 class="mb-3 text-sm font-semibold text-gray-700">Profil Pasien</h2>
			<div class="grid grid-cols-2 gap-4">
				<div>
					<p class="text-sm text-gray-500">Nama</p>
					<p class="font-medium text-slate-800">{queue.visit.patient.user.name}</p>
				</div>
				<div>
					<p class="text-sm text-gray-500">NIK</p>
					<p class="font-medium text-slate-800">{queue.visit.patient.nik}</p>
				</div>
				<div>
					<p class="text-sm text-gray-500">Poli</p>
					<p class="font-medium text-slate-800">{queue.visit.polyclinic.name}</p>
				</div>
				<div>
					<p class="text-sm text-gray-500">Dokter</p>
					<p class="font-medium text-slate-800">{queue.visit.doctor.user.name}</p>
				</div>
			</div>
			<p class="mt-3 text-xs text-gray-500">
				{(queue.visit.patient.birth_date ?? '').slice(0,10) ?? '—'} &middot; {queue.visit.patient.gender}
			</p>
		</div>

		<!-- Kartu 2: Allergy Alert -->
		<div class="rounded-xl border bg-white p-5 shadow-sm">
			<h2 class="mb-3 text-sm font-semibold text-gray-700">Allergy Alert</h2>
			{#if queue.visit.patient.allergies}
				<div class="rounded-lg bg-red-50 border-l-4 border-red-600 p-3 text-red-800">
					<p class="text-sm font-medium">⚠️ PERINGATAN ALERGI PASIEN: {queue.visit.patient.allergies}</p>
					<button type="button" class="mt-2 text-xs font-medium text-red-600 hover:underline">
						+ Tambah / Edit Alergi
					</button>
				</div>
			{:else}
				<span class="inline-flex items-center rounded-full bg-emerald-100 px-3 py-1 text-xs font-medium text-emerald-700">
					✅ Tidak ada riwayat alergi tercatat
				</span>
			{/if}
		</div>

		<!-- Kartu 3: Hasil Pemeriksaan (termasuk Tanda Vital) -->
		<div class="rounded-xl border bg-white p-5 shadow-sm">
			<h2 class="mb-3 text-sm font-semibold text-gray-700">Hasil Pemeriksaan</h2>
			<div class="grid grid-cols-4 gap-3">
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600">TD (mmHg)</label>
					<input type="text" placeholder="120/80" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
				</div>
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600">Suhu (°C)</label>
					<input type="text" placeholder="36.5" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
				</div>
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600">Nadi (bpm)</label>
					<input type="text" placeholder="72" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
				</div>
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600">BB (kg)</label>
					<input type="text" placeholder="60" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
				</div>
			</div>
			<div class="mt-3 space-y-3">
				<div>
					<label class="mb-1 block text-sm" for="examination_result">Hasil Pemeriksaan</label>
					<textarea id="examination_result" bind:value={form.examination_result} required rows="3" class="w-full rounded-lg border px-3 py-2"></textarea>
				</div>
				<div>
					<label class="mb-1 block text-sm" for="diagnosis">Diagnosis (ICD-10)</label>
					<textarea id="diagnosis" bind:value={form.diagnosis} required rows="3" class="w-full rounded-lg border px-3 py-2"></textarea>
				</div>
				<div>
					<label class="mb-1 block text-sm" for="treatment">Tindakan (pilih)</label>
					<select id="treatment" bind:value={form.treatment} class="w-full rounded-lg border px-3 py-2">
						<option value="">Pilih tindakan</option>
						<option value="konsultasi">Konsultasi Umum</option>
						<option value="nebulizer">Nebulizer</option>
						<option value="perawatan_luka">Perawatan Luka</option>
						<option value="cek_gula">Cek Gula Darah</option>
					</select>
				</div>
			</div>
		</div>

		<!-- Kartu 4: Resep Obat -->
		<div class="rounded-xl border bg-white p-5 shadow-sm">
			<h2 class="mb-3 text-sm font-semibold text-gray-700">Resep Obat</h2>
			<div class="mb-2 flex items-center justify-between">
				<p class="text-sm font-medium">Resep Obat</p>
				<button type="button" onclick={tambahObat} class="text-sm text-teal-700 hover:underline">
					+ Tambah Obat
				</button>
			</div>
			{#each resepItems as item, i}
				<div class="mb-2 flex gap-2">
					<select bind:value={item.medicine_id} class="flex-1 rounded-lg border px-2 py-1.5 text-sm">
						{#each medicines as med}
							<option value={med.id}>{med.name} — Stok: {med.stock}</option>
						{/each}
					</select>
					<input type="number" bind:value={item.quantity} min="1" class="w-16 rounded-lg border px-2 py-1.5 text-sm" />
					<input bind:value={item.dosage} placeholder="Dosis" class="flex-1 rounded-lg border px-2 py-1.5 text-sm" />
					<button type="button" onclick={() => hapusObat(i)} class="text-red-500">&times;</button>
				</div>
			{/each}
		</div>

		<!-- Kartu 5: Tindak Lanjut / Keputusan Akhir -->
		<div class="rounded-xl border bg-white p-5 shadow-sm">
			<h2 class="mb-3 text-sm font-semibold text-gray-700">Tindak Lanjut / Keputusan Akhir</h2>
			<div class="grid grid-cols-2 gap-3">
				<label class="flex items-center gap-2 rounded-lg border border-teal-200 p-3 cursor-pointer hover:bg-teal-50">
					<input type="radio" name="decision" value="selesai" bind:group={form.decision} class="rounded border-teal-300 text-teal-600" />
					<span class="text-sm font-medium">Selesai / Rawat Jalan</span>
				</label>
				<label class="flex items-center gap-2 rounded-lg border border-amber-200 p-3 cursor-pointer hover:bg-amber-50">
					<input type="radio" name="decision" value="rujukan" bind:group={form.decision} class="rounded border-amber-300 text-amber-600" />
					<span class="text-sm font-medium">Rujuk ke RS Lain</span>
				</label>
			</div>
			{#if form.decision === 'rujukan'}
				<div class="mt-3 space-y-3 rounded-lg bg-amber-50 p-4 ring-1 ring-amber-200">
					<p class="text-sm font-medium text-amber-800">Form Rujukan</p>
					<div>
						<label class="mb-1 block text-xs font-medium text-amber-700">Poli Spesialis Tujuan</label>
						<select bind:value={form.rujukan_poli} class="w-full rounded-lg border border-amber-300 px-3 py-2 text-sm">
							<option value="">Pilih poli</option>
							<option value="penyakit_dalam">Poli Penyakit Dalam</option>
							<option value="anak">Poli Anak</option>
							<option value="bedah">Poli Bedah</option>
							<option value="kandungan">Poli Kandungan</option>
							<option value="igd">IGD</option>
						</select>
					</div>
					<div>
						<label class="mb-1 block text-xs font-medium text-amber-700">Rumah Sakit Tujuan (opsional)</label>
						<input type="text" bind:value={form.rujukan_rs} placeholder="Saran dokter, finalisasi petugas" class="w-full rounded-lg border border-amber-300 px-3 py-2 text-sm" />
					</div>
					<div>
						<label class="mb-1 block text-sm" for="alasan">Alasan Medis / Indikasi Rujukan <span class="text-red-500">*</span></label>
						<textarea id="alasan" bind:value={form.alasan} required rows="3" class="w-full rounded-lg border px-3 py-2"></textarea>
					</div>
					<div class="rounded-lg bg-white p-3 ring-1 ring-amber-200">
						<p class="text-xs font-medium text-amber-700">Ringkasan Rujukan (otomatis)</p>
						<p class="text-sm text-amber-900">{form.alasan}</p>
					</div>
				</div>
			{/if}
		</div>

		{#if error}<p class="text-sm text-red-600">{error}</p>{/if}

		<button
			type="submit"
			onclick={simpan}
			disabled={working}
			class="w-full rounded-lg bg-teal-600 py-2.5 text-white hover:bg-teal-700 disabled:opacity-50"
		>
			{working ? 'Menyimpan...' : 'Simpan Rekam Medis'}
		</button>
	</div>
{/if}
