<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';
	import { auth, requireRole } from '$lib/auth.svelte.js';
	import ContactAdminModal from '$lib/components/ContactAdminModal.svelte';

	let summary = $state(null);
	let prescriptions = $state([]);
	let mySchedules = $state([]);
	let loading = $state(true);
	let activeTab = $state('menunggu');
	let working = $state(null);
	let feedback = $state('');
	let errorMsg = $state('');

	const isAdmin = $derived(auth.user?.role === 'admin');

	const dayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

	function timeToMinutes(t) {
		if (!t) return null;
		const [h, m] = String(t).slice(0, 5).split(':').map(Number);
		if (Number.isNaN(h) || Number.isNaN(m)) return null;
		return h * 60 + m;
	}

	const isOnDuty = $derived.by(() => {
		if (isAdmin) return true;
		if (!mySchedules.length) return false;
		const now = new Date();
		const todayName = dayNames[now.getDay()].toLowerCase();
		const nowMin = now.getHours() * 60 + now.getMinutes();

		return mySchedules.some((s) => {
			const sDay = String(s.day_of_week ?? s.day ?? '').toLowerCase();
			if (sDay !== todayName) return false;
			const startMin = timeToMinutes(s.start_time);
			const endMin = timeToMinutes(s.end_time);
			if (startMin === null || endMin === null) return true;
			return nowMin >= startMin && nowMin <= endMin;
		});
	});

	const canOperate = $derived(!isAdmin && isOnDuty);

	const tabs = [
		{ key: 'menunggu', label: 'Menunggu' },
		{ key: 'tertunda', label: 'Tertunda' },
		{ key: 'diproses', label: 'Diproses' },
		{ key: 'selesai', label: 'Selesai' }
	];

	onMount(async () => {
		if (!requireRole('farmasi', 'admin')) return;
		await loadAll();
		loading = false;
	});

	async function loadAll(tab = activeTab) {
		errorMsg = '';
		const requests = [
			api.get('/dashboard/pharmacy'),
			api.get(`/prescriptions?status=${tab}`)
		];
		if (!isAdmin) {
			requests.push(api.get('/staff-schedules'));
		}

		const [s, p, st] = await Promise.all(requests);
		summary = s.data;
		prescriptions = p.data;
		if (!isAdmin) {
			mySchedules = Array.isArray(st?.data) ? st.data : [];
		}
	}

	async function gantiTab(tab) {
		activeTab = tab;
		feedback = '';
		errorMsg = '';
		const res = await api.get(`/prescriptions?status=${tab}`);
		prescriptions = res.data;
	}

	async function proses(id) {
		if (!canOperate) return;
		working = id;
		feedback = '';
		errorMsg = '';
		try {
			await api.patch(`/prescriptions/${id}/process`, {});
			feedback = 'Resep mulai diproses dan stok obat telah diperbarui.';
			await loadAll(activeTab);
		} catch (err) {
			errorMsg =
				err.message +
				(err.shortages
					? '\n' + err.shortages.map((s) => `${s.medicine}: butuh ${s.needed}, tersedia ${s.available}`).join('\n')
					: '');
		} finally {
			working = null;
		}
	}

	async function tunda(id) {
		if (!canOperate) return;
		working = id;
		feedback = '';
		errorMsg = '';
		try {
			await api.patch(`/prescriptions/${id}/hold`, {});
			feedback = 'Resep ditandai tertunda.';
			await loadAll(activeTab);
		} catch (err) {
			errorMsg = err?.message || 'Gagal menunda resep.';
		} finally {
			working = null;
		}
	}

	async function selesaikan(id) {
		if (!canOperate) return;
		working = id;
		feedback = '';
		errorMsg = '';
		try {
			const res = await api.patch(`/prescriptions/${id}/complete`, {});
			feedback = res?.message || 'Obat telah diserahkan. Resep masuk ke tab Selesai dan siap dibayar di Petugas.';
			activeTab = 'selesai';
			await loadAll('selesai');
		} catch (err) {
			errorMsg = err?.message || 'Gagal menyerahkan obat.';
		} finally {
			working = null;
		}
	}
</script>

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
	<div>
		<h1 class="mb-1 text-xl font-bold text-gray-800">Selamat datang, {auth.user?.name}</h1>
		<p class="text-sm text-gray-500">
			{isAdmin ? 'Mode pantau resep dan stok obat hari ini.' : 'Ringkasan resep hari ini.'}
		</p>
	</div>
	{#if !isAdmin}
		<ContactAdminModal roleName="Farmasi" />
	{/if}
</div>

{#if isAdmin}
	<div class="mb-4 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-800">
		Mode Pantau Administrator: Pemrosesan resep dan penyerahan obat dilakukan oleh Petugas Farmasi.
	</div>
{:else if !loading && !isOnDuty}
	<div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-xs font-medium text-amber-900">
		Di luar jadwal shift Anda: Pemrosesan resep dan penyerahan obat dikunci hingga jadwal shift aktif.
	</div>
{/if}

<!-- Jadwal Tugas Saya di atas -->
{#if !isAdmin}
	<div class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
		<div class="mb-3 flex items-center justify-between">
			<h2 class="text-base font-semibold text-slate-800">Jadwal Tugas Saya</h2>
			<span
				class="rounded-full px-2.5 py-0.5 text-xs font-semibold {isOnDuty
					? 'bg-emerald-100 text-emerald-700'
					: 'bg-amber-100 text-amber-800'}"
			>
				{isOnDuty ? 'Sedang Bertugas' : 'Di Luar Jadwal'}
			</span>
		</div>

		{#if loading}
			<p class="text-sm text-slate-500">Memuat jadwal...</p>
		{:else if mySchedules.length === 0}
			<p class="text-sm text-slate-500">Belum ada jadwal shift yang diatur oleh Admin.</p>
		{:else}
			<div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
				{#each mySchedules as s}
					<div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3">
						<div class="flex items-center justify-between">
							<span class="text-sm font-semibold text-slate-800">{s.day_of_week}</span>
							<span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-medium text-teal-800">
								{s.shift_name}
							</span>
						</div>
						<p class="mt-1 font-mono text-xs text-slate-700">{s.start_time} - {s.end_time}</p>
						{#if s.notes}
							<p class="mt-1 text-xs text-slate-500">{s.notes}</p>
						{/if}
					</div>
				{/each}
			</div>
		{/if}
	</div>
{/if}

{#if loading}
	<p class="text-sm text-gray-500">Memuat...</p>
{:else if summary}
	<div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
		<div class="rounded-xl border bg-white p-4 text-center shadow-sm">
			<p class="text-2xl font-bold text-amber-600">{summary.menunggu}</p>
			<p class="text-xs text-gray-500">Menunggu</p>
		</div>
		<div class="rounded-xl border bg-white p-4 text-center shadow-sm">
			<p class="text-2xl font-bold text-red-500">{summary.tertunda}</p>
			<p class="text-xs text-gray-500">Tertunda</p>
		</div>
		<div class="rounded-xl border bg-white p-4 text-center shadow-sm">
			<p class="text-2xl font-bold text-blue-500">{summary.diproses}</p>
			<p class="text-xs text-gray-500">Diproses</p>
		</div>
		<div class="rounded-xl border bg-white p-4 text-center shadow-sm">
			<p class="text-2xl font-bold text-teal-600">{summary.selesai}</p>
			<p class="text-xs text-gray-500">Selesai</p>
		</div>
	</div>

	{#if summary.stok_menipis?.length > 0}
		<div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
			Stok menipis: {summary.stok_menipis.map((m) => `${m.name} (${m.stock} ${m.unit})`).join(', ')}
		</div>
	{/if}

	{#if feedback}
		<div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
			{feedback}
		</div>
	{/if}

	{#if errorMsg}
		<div class="mt-4 whitespace-pre-line rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
			{errorMsg}
		</div>
	{/if}

	<div class="mt-6 flex gap-2 border-b">
		{#each tabs as tab}
			<button
				type="button"
				onclick={() => gantiTab(tab.key)}
				class="px-4 py-2 text-sm {activeTab === tab.key
					? 'border-b-2 border-teal-600 font-medium text-teal-700'
					: 'text-gray-500'}"
			>
				{tab.label}
			</button>
		{/each}
	</div>

	<div class="mt-4 space-y-3">
		{#if prescriptions.length === 0}
			<p class="text-sm text-gray-500">Tidak ada resep.</p>
		{/if}
		{#each prescriptions as resep}
			<div class="rounded-xl border bg-white p-4 shadow-sm">
				<div class="flex items-start justify-between gap-2">
					<div>
						<p class="font-medium text-gray-800">
							{resep.medical_record.visit.patient.user.name}
						</p>
						<p class="text-xs text-gray-500">
							{resep.medical_record.visit.doctor.user.name}
						</p>
					</div>
					<div class="flex items-center gap-2">
						{#if resep.status === 'selesai'}
							<span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-medium text-emerald-700">
								Selesai &bull; Siap Bayar di Petugas
							</span>
						{:else if isAdmin}
							<span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">
								Pantau saja
							</span>
						{:else if !canOperate}
							<span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800">
								Di luar jadwal
							</span>
						{:else if resep.status === 'menunggu'}
							<button
								type="button"
								onclick={() => tunda(resep.id)}
								disabled={working === resep.id}
								class="rounded-lg border px-3 py-1.5 text-sm hover:bg-gray-50 disabled:opacity-50"
							>
								Tandai Tertunda
							</button>
							<button
								type="button"
								onclick={() => proses(resep.id)}
								disabled={working === resep.id}
								class="rounded-lg bg-teal-600 px-3 py-1.5 text-sm text-white hover:bg-teal-700 disabled:opacity-50"
							>
								Proses
							</button>
						{:else if resep.status === 'tertunda'}
							<button
								type="button"
								onclick={() => proses(resep.id)}
								disabled={working === resep.id}
								class="rounded-lg bg-teal-600 px-3 py-1.5 text-sm text-white hover:bg-teal-700 disabled:opacity-50"
							>
								Proses Ulang
							</button>
						{:else if resep.status === 'diproses'}
							<button
								type="button"
								onclick={() => selesaikan(resep.id)}
								disabled={working === resep.id}
								class="rounded-lg bg-teal-600 px-3 py-1.5 text-sm text-white hover:bg-teal-700 disabled:opacity-50"
							>
								{working === resep.id ? 'Menyerahkan...' : 'Serahkan Obat'}
							</button>
						{/if}
					</div>
				</div>
				<ul class="mt-2 text-sm text-gray-600">
					{#each resep.items as item}
						<li>{item.medicine.name} &times;{item.quantity} &mdash; {item.dosage}</li>
					{/each}
				</ul>
			</div>
		{/each}
	</div>
{/if}