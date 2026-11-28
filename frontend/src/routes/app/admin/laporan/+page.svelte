<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';
	import { requireRole } from '$lib/auth.svelte.js';
	import { page } from '$app/state';

// ====== ICONS ======
import {
	LayoutDashboard,
	Users,
	User,
	Activity,
	Stethoscope,
	PieChart,
	DollarSign,
	TrendingUp,
	TrendingDown,
	AlertTriangle,
	CheckCircle,
	XCircle,
	ArrowUpRight,
	ArrowDownRight,
	Table,
	BarChart3,
	FileSpreadsheet,
	Printer,
	Download,
	RefreshCw,
	Search,
	X,
	Lock,
	CalendarDays,
	ClipboardList,
	ClipboardCheck
} from 'lucide-svelte';

	let data = $state(null);
	let loading = $state(true);
	let error = $state('');
	let from = $state('');
	let to = $state('');
	let filterPoli = $state('');
	let filterDokter = $state('');
	let searchKeyword = $state('');
	let debounceTimer;
	let dashboard = $state(null);
	let report = $state(null);

	const emptyD = { total_pasien: 0, total_dokter: 0, kunjungan_hari_ini: 0, antrian_menunggu: 0, pendapatan_hari_ini: 0, pembayaran_tertunda: 0, resep_menunggu: 0, resep_selesai: 0 };

	const poliColors = {
		'Poli Umum': 'bg-sky-100 text-sky-700 ring-sky-200',
		'Poli Gigi': 'bg-orange-100 text-orange-700 ring-orange-200',
		'Poli Anak': 'bg-pink-100 text-pink-700 ring-pink-200',
		'Poli Kandungan': 'bg-violet-100 text-violet-700 ring-violet-200',
		'Poli Penyakit Dalam': 'bg-blue-100 text-blue-700 ring-blue-200',
		'Poli Mata': 'bg-cyan-100 text-cyan-700 ring-cyan-200',
		'Poli THT': 'bg-indigo-100 text-indigo-700 ring-indigo-200',
		'Poli Kulit & Kelamin': 'bg-amber-100 text-amber-700 ring-amber-200'
	};

	onMount(async () => {
		if (!requireRole('admin')) return;
		await loadDashboard();
		await loadReport();
	});

	async function loadDashboard() {
		try {
			const res = await api.get('/dashboard/admin');
			dashboard = res.data;
		} catch (e) {
			error = e.message || 'Gagal memuat dashboard admin';
		}
	}

	async function loadReport() {
		loading = true;
		error = '';
		try {
			const params = new URLSearchParams();
			if (from) params.append('from', from);
			if (to) params.append('to', to);
			if (filterPoli) params.append('poli', filterPoli);
			if (searchKeyword) {
				params.append('q', searchKeyword);
			}
			const qs = params.toString();
			const res = await api.get('/reports' + (qs ? '?' + qs : ''));
			report = res.data;
			dashboard = report?.dashboard ?? {};
		} catch (e) {
			error = e.message || 'Gagal memuat laporan';
		} finally {
			loading = false;
		}
	}

	function fmtDate(d) {
		try { return new Date(d).toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' }); } catch { return d; }
	}
	function fmtRp(n) { return 'Rp ' + Number(n).toLocaleString('id-ID'); }
	function fmtDateShort(d) {
		try { return new Date(d).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }); } catch { return d; }
	}

	function debouncedLoadReport() {
		clearTimeout(debounceTimer);
		debounceTimer = setTimeout(() => loadReport(), 400);
	}

	const tabs = [
		{ key: 'dashboard', label: 'Ringkasan', icon: LayoutDashboard },
		{ key: 'trending', label: 'Kunjungan 7 Hari', icon: TrendingUp },
		{ key: 'poli', label: 'Per Poli', icon: PieChart },
		{ key: 'dokter', label: 'Dokter', icon: Doctor },
		{ key: 'umum', label: 'Statistik Umum', icon: Users }
	];
	let activeTab = $derived(page.url.searchParams.get('tab') || 'dashboard');

	$effect(() => {
		if (activeTab) {
			const params = new URLSearchParams(page.url.searchParams);
			params.set('tab', activeTab);
			history.replaceState(null, '', '?' + params.toString());
			loadReport();
		}
	});
</script>

<div class="flex flex-wrap items-start justify-between gap-3">
	<div>
		<div class="flex items-center gap-2 text-sm text-gray-400">
			<LayoutDashboard class="h-4 w-4 text-teal-600" />
			<span>SistemKlinik</span>
		</div>
		<h1 class="text-xl font-bold text-gray-900">Laporan & Statistik</h1>
		<p class="text-sm text-gray-500">Pantau kinerja klinik: kunjungan, antrian, pendapatan, dan stok resep.</p>
	</div>
	<div class="flex flex-wrap gap-2 print:hidden">
		<button onclick={loadDashboard} class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50"><RefreshCw class="h-3.5 w-3.5" /> Muat Ulang</button>
	</div>
</div>

<!-- Filter -->
<div class="mt-4 flex flex-wrap gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
	<div class="flex items-center gap-2">
		<CalendarDays class="h-4 w-4 text-gray-400" />
		<span class="text-xs text-gray-500">Periode</span>
	</div>
	<div class="flex gap-2">
		<input type="date" bind:value={from} oninput={debouncedLoadReport} class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs" placeholder="Dari" />
		<input type="date" bind:value={to} oninput={debouncedLoadReport} class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs" placeholder="Sampai" />
	</div>
	<div class="flex items-center gap-2 ml-auto">
		<Search class="h-4 w-4 text-gray-400" />
		<input bind:value={searchKeyword} oninput={debouncedLoadReport} placeholder="Cari poli/dokter..." class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs" />
	</div>
	<button onclick={loadReport} class="inline-flex items-center gap-2 rounded-lg bg-teal-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-700"><RefreshCw class="h-3.5 w-3.5" /> Filter</button>
	<button onclick={() => { from=''; to=''; filterPoli=''; searchKeyword=''; loadReport(); }} class="inline-flex items-center gap-2 text-xs text-gray-400 hover:text-gray-600"><X class="h-3.5 w-3.5" /> Reset</button>
</div>

{#if loading}
	<div class="mt-4 flex items-center justify-center py-12"><span class="h-8 w-8 animate-spin rounded-full border-2 border-teal-600 border-t-transparent"></span></div>
{:else if error}
	<div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{error}</div>
{:else if report}
	<div class="mt-4">
		<!-- Tab Nav -->
		<div class="mb-4 flex gap-1 border-b border-slate-200">
			{#each tabs as t}
				<button
					class="flex items-center gap-2 rounded-t-lg px-4 py-2.5 text-sm font-medium {activeTab === t.key ? 'bg-teal-600 text-white border-b-2 border-teal-600' : 'text-gray-500 hover:bg-white hover:text-gray-700 border-transparent'}"
				>
					<svelte:component this={t.icon} class="h-4 w-4" />
					{t.label}
				</button>
			{/each}
		</div>

		<!-- Tab: Ringkasan/Dashboard -->
		{#if activeTab === 'dashboard'}
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between">
						<div>
							<p class="text-xs font-medium text-gray-500">Total Pasien</p>
							<p class="mt-1 text-2xl font-bold text-gray-900">{report.dashboard.total_pasien ?? 0}</p>
						</div>
						<div class="flex h-11 w-11 items-center justify-center rounded-xl bg-teal-50 text-teal-600 ring-1 ring-teal-100"><User class="h-5 w-5" /></div>
					</div>
					<p class="mt-1 text-xs text-gray-400">Terdaftar di sistem</p>
				</div>
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between">
						<div>
							<p class="text-xs font-medium text-gray-500">Total Dokter</p>
							<p class="mt-1 text-2xl font-bold text-gray-900">{report.dashboard.total_dokter ?? 0}</p>
						</div>
						<div class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-blue-600 ring-1 ring-blue-100"><Doctor class="h-5 w-5" /></div>
					</div>
					<p class="mt-1 text-xs text-gray-400">Aktif di klinik</p>
				</div>
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between">
						<div>
							<p class="text-xs font-medium text-gray-500">Kunjungan Hari Ini</p>
							<p class="mt-1 text-2xl font-bold text-teal-600">{report.dashboard.kunjungan_hari_ini ?? 0}</p>
						</div>
						<div class="flex h-11 w-11 items-center justify-center rounded-xl bg-amber-50 text-amber-600 ring-1 ring-amber-100"><Activity class="h-5 w-5" /></div>
					</div>
					<p class="mt-1 text-xs text-gray-400">{new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })}</p>
				</div>
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between">
						<div>
							<p class="text-xs font-medium text-gray-500">Pendapatan Hari Ini</p>
							<p class="mt-1 text-2xl font-bold text-teal-600">{fmtRp(report.dashboard.pendapatan_hari_ini ?? 0)}</p>
						</div>
						<div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100"><DollarSign class="h-5 w-5" /></div>
					</div>
					<p class="mt-1 text-xs text-gray-400">Pembayaran lunas (paid_at hari ini)</p>
				</div>
			</div>

			<div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between mb-3">
						<h2 class="text-sm font-bold text-gray-800 flex items-center gap-2"><Activity class="h-4 w-4 text-teal-600" /> Kunjungan 7 Hari Terakhir</h2>
						<span class="text-xs text-gray-400">Total: {report.kunjungan_7_hari?.reduce((a, r) => a + (r.total ?? 0), 0) ?? 0}</span>
					</div>
					<p class="text-xs text-gray-500 mb-3">Jumlah kunjungan per hari</p>
					{#if !report.kunjungan_7_hari?.length}
						<p class="rounded-lg bg-gray-50 px-3 py-6 text-center text-sm text-gray-500">Belum ada data.</p>
					{:else}
						<div class="space-y-3">
							{#each report.kunjungan_7_hari as row}
								<div class="flex items-center gap-3">
									<span class="w-28 shrink-0 text-xs text-gray-500">{fmtDateShort(row.visit_date)}</span>
									<div class="flex-1 h-2.5 overflow-hidden rounded-full bg-gray-100">
										<div class="h-full rounded-full bg-teal-600" style="width: {(Number(row.total) / Math.max(...(report.kunjungan_7_hari.map(r => Number(r.total))), 1)) * 100}%"></div>
									</div>
									<span class="w-8 text-right font-bold text-gray-800">{row.total}</span>
								</div>
							{/each}
						</div>
					{/if}
				</div>

				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between mb-3">
						<h2 class="text-sm font-bold text-gray-800 flex items-center gap-2"><PieChart class="h-4 w-4 text-teal-600" /> Kunjungan per Poli Hari Ini</h2>
					</div>
					<p class="text-xs text-gray-500 mb-3">Distribusi pasien berdasarkan poli</p>
					{#if !report.kunjungan_per_poli_hari_ini?.length}
						<p class="rounded-lg bg-gray-50 px-3 py-6 text-center text-sm text-gray-500">Belum ada kunjungan hari ini.</p>
					{:else}
						<div class="space-y-3">
							{#each report.kunjungan_per_poli_hari_ini as row}
								<div>
									<div class="mb-1 flex items-center justify-between text-sm">
										<span class="font-medium text-gray-700 flex items-center gap-2">
											<span class="h-2 w-2 rounded-full {poliColors[row.poli] ?? 'bg-gray-400'}"></span>
											{row.poli}
										</span>
										<span class="font-bold text-gray-800">{row.total}</span>
									</div>
									<div class="h-2 overflow-hidden rounded-full bg-gray-100">
										<div class="h-full rounded-full bg-slate-700" style="width: {(Number(row.total) / Math.max(...(report.kunjungan_per_poli_hari_ini.map(r => Number(r.total))), 1)) * 100}%"></div>
									</div>
								</div>
							{/each}
						</div>
					{/if}
				</div>
			</div>

			<!-- Detail & Aksi -->
			<div class="mt-6 grid grid-cols-1 gap-4 xl:grid-cols-2">
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<h2 class="text-sm font-bold text-gray-800 mb-3 flex items-center gap-2"><ClipboardList class="h-4 w-4 text-teal-600" /> Detail Laporan</h2>
					<div class="grid grid-cols-2 gap-3 text-sm">
						<div class="rounded-lg bg-gray-50 p-3">
							<p class="text-xs text-gray-500">Antrian Menunggu</p>
							<p class="text-lg font-bold text-amber-600">{report.dashboard.antrian_menunggu ?? 0}</p>
						</div>
						<div class="rounded-lg bg-gray-50 p-3">
							<p class="text-xs text-gray-500">Pembayaran Tertunda</p>
							<p class="text-lg font-bold text-red-600">{report.dashboard.pembayaran_tertunda ?? 0}</p>
						</div>
						<div class="rounded-lg bg-gray-50 p-3">
							<p class="text-xs text-gray-500">Resep Menunggu</p>
							<p class="text-lg font-bold text-amber-600">{report.dashboard.resep_menunggu ?? 0}</p>
						</div>
						<div class="rounded-lg bg-gray-50 p-3">
							<p class="text-xs text-gray-500">Resep Selesai</p>
							<p class="text-lg font-bold text-emerald-600">{report.dashboard.resep_selesai ?? 0}</p>
						</div>
					</div>
				</div>
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between mb-3">
						<h2 class="text-sm font-bold text-gray-800 flex items-center gap-2"><Download class="h-4 w-4 text-teal-600" /> Aksi</h2>
					</div>
					<div class="space-y-2">
						<button class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-medium text-slate-700 hover:bg-slate-50 transition"><FileSpreadsheet class="h-3.5 w-3.5 mr-2 inline" /> Unduh CSV</button>
						<button class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-medium text-slate-700 hover:bg-slate-50 transition"><Printer class="h-3.5 w-3.5 mr-2 inline" /> Cetak / PDF</button>
						<button class="w-full rounded-xl bg-teal-600 px-4 py-2.5 text-xs font-semibold text-white hover:bg-teal-700 transition"><RefreshCw class="h-3.5 w-3.5 mr-2 inline" /> Export Lengkap</button>
					</div>
				</div>
			</div>
		{/if}

		<!-- Tab: Trending/7 Hari -->
		{#if activeTab === 'trending'}
			<div class="mt-2">
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<h2 class="text-sm font-bold text-gray-800 mb-3 flex items-center gap-2"><TrendingUp class="h-4 w-4 text-teal-600" /> Jumlah Kunjungan Per Hari</h2>
					{#if !report.kunjungan_7_hari?.length}
						<p class="rounded-lg bg-gray-50 px-3 py-6 text-center text-sm text-gray-500">Belum ada data.</p>
					{:else}
						<div class="space-y-2">
							{#each report.kunjungan_7_hari as row}
								<div class="flex items-center gap-3">
									<span class="w-28 shrink-0 text-xs text-gray-500">{fmtDateShort(row.visit_date)}</span>
									<div class="flex-1 h-3 overflow-hidden rounded-full bg-gray-100">
										<div class="h-full rounded-full bg-teal-600" style="width: {(Number(row.total) / Math.max(...(report.kunjungan_7_hari.map(r => Number(r.total))), 1)) * 100}%"></div>
									</div>
									<span class="w-8 text-right font-bold text-gray-800">{row.total}</span>
								</div>
							{/each}
						</div>
					{/if}
				</div>
			</div>
		{/if}

		<!-- Tab: Per Poli -->
		{#if activeTab === 'poli'}
			<div class="mt-2">
				<div class="overflow-x-auto rounded-xl border border-slate-100 bg-white shadow-sm">
					<table class="w-full text-left text-sm">
						<thead class="bg-slate-50 text-xs text-gray-500">
							<tr>
								<th class="px-4 py-3">Poli</th>
								<th class="px-4 py-3 text-right">Kunjungan Hari Ini</th>
								<th class="px-4 py-3 text-right">Persen</th>
							</tr>
						</thead>
						<tbody>
							{#each report.kunjungan_per_poli_hari_ini ?? [] as row}
								<tr class="border-t">
									<td class="px-4 py-3"><span class="font-medium text-gray-800">{row.poli}</span></td>
									<td class="px-4 py-3 text-right font-mono">{row.total}</td>
									<td class="px-4 py-3 text-right text-xs text-gray-500">{(Number(row.total) / Math.max(...(report.kunjungan_per_poli_hari_ini.map(r => Number(r.total))), 1)) * 100}%</td>
								</tr>
							{/each}
						</tbody>
					</table>
				</div>
			</div>
		{/if}

		<!-- Tab: Dokter -->
		{#if activeTab === 'dokter'}
			<div class="mt-2">
				<div class="overflow-x-auto rounded-xl border border-slate-100 bg-white shadow-sm">
					<table class="w-full text-left text-sm">
						<thead class="bg-slate-50 text-xs text-gray-500">
							<tr>
								<th class="px-4 py-3">Dokter</th>
								<th class="px-4 py-3">Poli</th>
								<th class="px-4 py-3">Spesialisasi</th>
								<th class="px-4 py-3 text-right">Kunjungan Hari Ini</th>
							</tr>
						</thead>
						<tbody>
							{#each report.kunjungan_per_dokter ?? [] as d}
								<tr class="border-t hover:bg-slate-50/60">
									<td class="px-4 py-3"><p class="font-medium text-gray-800">{d.name}</p><p class="text-xs text-gray-500">{d.doctor_code} · {d.specialization}</p></td>
									<td class="px-4 py-3 text-xs text-gray-600">{d.poli}</td>
									<td class="px-4 py-3 text-xs text-gray-500">{d.specialization}</td>
									<td class="px-4 py-3 text-right font-mono">{d.antrian_hari_ini}</td>
								</tr>
							{/each}
						</tbody>
					</table>
				</div>
			</div>
		{/if}

		<!-- Tab: Statistik Umum -->
		{#if activeTab === 'umum'}
			<div class="mt-2 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
				<div class="rounded-xl border bg-white p-4 shadow-sm">
					<div class="flex items-center gap-2"><Users class="h-5 w-5 text-teal-600" /></div>
					<p class="mt-2 text-2xl font-bold text-gray-800">{report.dashboard.total_pasien ?? 0}</p>
					<p class="text-xs text-gray-500">Total Pasien</p>
				</div>
				<div class="rounded-xl border bg-white p-4 shadow-sm">
					<div class="flex items-center gap-2"><Doctor class="h-5 w-5 text-blue-600" /></div>
					<p class="mt-2 text-2xl font-bold text-gray-800">{report.dashboard.total_dokter ?? 0}</p>
					<p class="text-xs text-gray-500">Total Dokter</p>
				</div>
				<div class="rounded-xl border bg-white p-4 shadow-sm">
					<div class="flex items-center gap-2"><Activity class="h-5 w-5 text-amber-600" /></div>
					<p class="mt-2 text-2xl font-bold text-gray-800">{report.dashboard.kunjungan_hari_ini ?? 0}</p>
					<p class="text-xs text-gray-500">Kunjungan Hari Ini</p>
				</div>
				<div class="rounded-xl border bg-white p-4 shadow-sm">
					<div class="flex items-center gap-2"><DollarSign class="h-5 w-5 text-emerald-600" /></div>
					<p class="mt-2 text-2xl font-bold text-gray-800">{fmtRp(report.dashboard.pendapatan_hari_ini ?? 0)}</p>
					<p class="text-xs text-gray-500">Pendapatan Hari Ini</p>
				</div>
			</div>
		{/if}
	</div>
{/if}
