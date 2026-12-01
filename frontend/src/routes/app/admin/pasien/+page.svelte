<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';
	import { requireRole } from '$lib/auth.svelte.js';

	let patients = $state([]);
	let loading = $state(true);
	let error = $state('');
	let search = $state('');
	let detail = $state(null);
	let loadingDetail = $state(false);
	let debounce;

	onMount(async () => {
		if (!requireRole('admin')) return;
		await load();
		loading = false;
	});

	async function load(q = '') {
		error = '';
		try {
			const path = q ? `/patients?search=${encodeURIComponent(q)}` : '/patients';
			const res = await api.get(path);
			patients = res.data ?? res ?? [];
		} catch (e) {
			error = e.message || 'Gagal memuat data pasien';
		}
	}

	function onSearchInput() {
		clearTimeout(debounce);
		debounce = setTimeout(() => load(search.trim()), 350);
	}

	async function openDetail(p) {
		loadingDetail = true;
		detail = p;
		try {
			const res = await api.get(`/patients/${p.id}`);
			detail = res.data ?? res ?? p;
		} catch (e) {
			error = e.message || 'Gagal memuat detail pasien';
		} finally {
			loadingDetail = false;
		}
	}
</script>

<h1 class="text-xl font-bold text-gray-800">Data Pasien</h1>
<p class="mb-4 text-sm text-gray-500">Sumber: <code>/patients</code> — cari nama, email, atau NIK.</p>

<div class="mb-4 flex flex-wrap items-center gap-2">
	<input
		bind:value={search}
		oninput={onSearchInput}
		placeholder="Cari nama / email / NIK..."
		class="w-full max-w-md rounded-lg border px-3 py-2 text-sm"
	/>
	<button
		type="button"
		onclick={() => load(search.trim())}
		class="rounded-lg border bg-white px-4 py-2 text-sm hover:bg-gray-50"
	>
		Cari
	</button>
	<button
		type="button"
		onclick={() => {
			search = '';
			load();
		}}
		class="text-sm text-teal-700 hover:underline"
	>
		Reset
	</button>
</div>

{#if loading}
	<p class="text-sm text-gray-500">Memuat...</p>
{:else if error}
	<p class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{error}</p>
{:else}
	<div class="overflow-x-auto rounded-xl border bg-white shadow-sm">
		<table class="w-full text-left text-sm">
			<thead class="bg-gray-50 text-xs text-gray-500">
				<tr>
					<th class="px-4 py-3">Pasien</th>
					<th class="px-4 py-3">NIK</th>
					<th class="px-4 py-3">Gender</th>
					<th class="px-4 py-3">Telepon</th>
					<th class="px-4 py-3">Alamat</th>
					<th class="px-4 py-3">Kunjungan</th>
				</tr>
			</thead>
			<tbody>
				{#each patients as p}
					<tr class="border-t hover:bg-gray-50">
						<td class="px-4 py-3">
							<p class="font-medium text-gray-800">{p.user?.name ?? '-'}</p>
							<p class="text-xs text-gray-500">{p.user?.email ?? ''}</p>
						</td>
						<td class="px-4 py-3 font-mono text-xs">{p.nik}</td>
						<td class="px-4 py-3">{p.gender === 'L' ? 'Laki-laki' : p.gender === 'P' ? 'Perempuan' : p.gender}</td>
						<td class="px-4 py-3">{p.phone ?? '-'}</td>
						<td class="max-w-[220px] truncate px-4 py-3 text-xs text-gray-600" title={p.address}>
							{p.address ?? '-'}
						</td>
						<td class="px-4 py-3">
							<button
								type="button"
								onclick={() => openDetail(p)}
								class="rounded-full bg-teal-50 px-3 py-1 text-xs font-medium text-teal-700 hover:bg-teal-100"
							>
								Lihat ({p.visits_count ?? 'detail'})
							</button>
						</td>
					</tr>
				{/each}
				{#if patients.length === 0}
					<tr>
						<td colspan="6" class="px-4 py-8 text-center text-sm text-gray-500">Tidak ada pasien ditemukan.</td>
					</tr>
				{/if}
			</tbody>
		</table>
	</div>
	<p class="mt-2 text-xs text-gray-500">Total: {patients.length} pasien</p>
{/if}

{#if detail}
	<div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
		<div class="w-full max-w-md rounded-2xl border bg-white p-5 shadow-xl">
			<div class="flex items-center justify-between border-b pb-3">
				<h2 class="text-base font-bold text-slate-800">Detail Pasien</h2>
				<button type="button" onclick={() => (detail = null)} class="text-sm text-slate-400 hover:text-slate-700">
					✕
				</button>
			</div>
			{#if loadingDetail}
				<p class="py-6 text-center text-sm text-slate-500">Memuat detail...</p>
			{:else}
				<div class="mt-4 space-y-2 text-sm text-slate-700">
					<p><span class="font-medium text-slate-500">Nama:</span> {detail.user?.name ?? '-'}</p>
					<p><span class="font-medium text-slate-500">Email:</span> {detail.user?.email ?? '-'}</p>
					<p><span class="font-medium text-slate-500">NIK:</span> <span class="font-mono">{detail.nik ?? '-'}</span></p>
					<p><span class="font-medium text-slate-500">Telepon:</span> {detail.phone ?? '-'}</p>
					<p><span class="font-medium text-slate-500">Alamat:</span> {detail.address ?? '-'}</p>
					<p><span class="font-medium text-slate-500">Total Kunjungan:</span> {detail.visits_count ?? '-'}</p>
				</div>
			{/if}
			<div class="mt-5 flex justify-end">
				<button
					type="button"
					onclick={() => (detail = null)}
					class="rounded-xl bg-teal-600 px-4 py-2 text-xs font-semibold text-white hover:bg-teal-700"
				>
					Tutup
				</button>
			</div>
		</div>
	</div>
{/if}