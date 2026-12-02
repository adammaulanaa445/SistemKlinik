<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';
	import { auth, requireRole } from '$lib/auth.svelte.js';
	import ContactAdminModal from '$lib/components/ContactAdminModal.svelte';

	let summary = $state(null);
	let loading = $state(true);
	let actingId = $state(null);
	let feedback = $state('');
	let errorMsg = $state('');

	const statusLabel = {
		menunggu: 'Menunggu',
		dipanggil: 'Dipanggil',
		diproses: 'Sedang Diperiksa',
		selesai: 'Selesai Hari Ini'
	};

	async function loadDashboard() {
		try {
			const res = await api.get('/dashboard/doctor');
			summary = res.data;
		} catch (e) {
			errorMsg = e?.message || 'Gagal memuat data dokter.';
		} finally {
			loading = false;
		}
	}

	async function panggilPasien(queueId) {
		actingId = queueId;
		feedback = '';
		errorMsg = '';
		try {
			await api.patch(`/queues/${queueId}/call`);
			feedback = 'Pasien berhasil dipanggil.';
			await loadDashboard();
		} catch (e) {
			errorMsg = e?.message || 'Gagal memanggil pasien.';
		} finally {
			actingId = null;
		}
	}

	async function mulaiPeriksa(queueId) {
		actingId = queueId;
		feedback = '';
		errorMsg = '';
		try {
			await api.patch(`/queues/${queueId}/start`);
			feedback = 'Pemeriksaan dimulai.';
			await loadDashboard();
		} catch (e) {
			errorMsg = e?.message || 'Gagal memulai pemeriksaan.';
		} finally {
			actingId = null;
		}
	}

	onMount(() => {
		if (!requireRole('dokter')) return;
		loadDashboard();
		const timer = setInterval(loadDashboard, 4000);
		return () => clearInterval(timer);
	});
</script>

<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
	<div>
		<h1 class="mb-1 text-xl font-bold text-gray-800">Selamat pagi, {auth.user?.name}</h1>
		<p class="text-sm text-gray-500">Ringkasan pasien Anda hari ini.</p>
	</div>
	<ContactAdminModal roleName="Dokter" />
</div>

{#if feedback}
	<div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800">
		{feedback}
	</div>
{/if}

{#if errorMsg}
	<div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700">
		{errorMsg}
	</div>
{/if}

{#if loading}
	<p class="text-sm text-gray-500">Memuat...</p>
{:else if summary}
	<div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
		<div class="rounded-xl border bg-white p-4 text-center shadow-sm">
			<p class="text-2xl font-bold text-gray-800">{summary.total_hari_ini}</p>
			<p class="text-xs text-gray-500">Kunjungan</p>
		</div>
		<div class="rounded-xl border bg-white p-4 text-center shadow-sm">
			<p class="text-2xl font-bold text-amber-600">{summary.menunggu}</p>
			<p class="text-xs text-gray-500">Menunggu</p>
		</div>
		<div class="rounded-xl border bg-white p-4 text-center shadow-sm">
			<p class="text-2xl font-bold text-teal-600">{summary.diproses}</p>
			<p class="text-xs text-gray-500">Sedang Diperiksa</p>
		</div>
		<div class="rounded-xl border bg-white p-4 text-center shadow-sm">
			<p class="text-2xl font-bold text-emerald-600">{summary.selesai}</p>
			<p class="text-xs text-gray-500">Selesai Hari Ini</p>
		</div>
	</div>

	<h2 class="mt-8 mb-3 font-semibold text-gray-700">Antrian Saya Hari Ini</h2>
	{#if summary.antrian_terbaru.length === 0}
		<p class="text-sm text-gray-500">Belum ada antrian menunggu.</p>
	{:else}
		<div class="space-y-2">
			{#each summary.antrian_terbaru as q}
				<div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-white px-4 py-3">
					<div>
						<p class="font-medium text-gray-800">{q.queue_number}</p>
						<p class="text-xs text-gray-500">{q.visit.patient.user.name}</p>
					</div>
					<div class="flex items-center gap-2">
						<span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-600">
							{statusLabel[q.status] ?? q.status}
						</span>
						{#if q.status === 'menunggu'}
							<button
								type="button"
								disabled={actingId === q.id}
								onclick={() => panggilPasien(q.id)}
								class="rounded-lg border border-teal-600 px-3 py-1.5 text-xs font-semibold text-teal-700 hover:bg-teal-50 disabled:opacity-50"
							>
								{actingId === q.id ? 'Memanggil...' : 'Panggil'}
							</button>
						{:else if q.status === 'dipanggil'}
							<button
								type="button"
								disabled={actingId === q.id}
								onclick={() => mulaiPeriksa(q.id)}
								class="rounded-lg bg-sky-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-sky-700 disabled:opacity-50"
							>
								{actingId === q.id ? 'Memulai...' : 'Mulai Periksa'}
							</button>
						{/if}
						<a
							href="/app/pemeriksaan/{q.visit_id}"
							class="rounded-lg bg-teal-600 px-3 py-1.5 text-sm text-white hover:bg-teal-700"
						>
							Lihat Detail
						</a>
					</div>
				</div>
			{/each}
		</div>
	{/if}
{/if}