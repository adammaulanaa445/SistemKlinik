<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';
	import { requireRole } from '$lib/auth.svelte.js';
	import {
		LayoutDashboard,
		Users,
		User,
		Activity,
		Stethoscope,
		PieChart,
		DollarSign,
		TrendingUp,
		FileSpreadsheet,
		Printer,
		RefreshCw,
		Search,
		X,
		CalendarDays,
		ClipboardList,
		Download
	} from 'lucide-svelte';

	let loading = $state(true);
	let error = $state('');
	let from = $state('');
	let to = $state('');
	let filterPoli = $state('');
	let searchKeyword = $state('');
	let debounceTimer;
	let report = $state(null);
	let activeTab = $state('dashboard');

	const poliColors = {
		'Poli Umum': 'bg-sky-500',
		'Poli Gigi': 'bg-orange-500',
		'Poli Anak': 'bg-pink-500',
		'Poli Kandungan': 'bg-violet-500',
		'Poli Penyakit Dalam': 'bg-blue-500',
		'Poli Mata': 'bg-cyan-500',
		'Poli THT': 'bg-indigo-500',
		'Poli Kulit & Kelamin': 'bg-amber-500'
	};

	const tabs = [
		{ key: 'dashboard', label: 'Ringkasan', icon: LayoutDashboard },
		{ key: 'trending', label: 'Kunjungan 7 Hari', icon: TrendingUp },
		{ key: 'poli', label: 'Per Poli', icon: PieChart },
		{ key: 'dokter', label: 'Dokter', icon: Stethoscope },
		{ key: 'umum', label: 'Statistik Umum', icon: Users }
	];

	let hasDateFilter = $derived(Boolean(from && to));
	let displayPendapatan = $derived(
		hasDateFilter ? (report?.pendapatan_total ?? 0) : (report?.dashboard?.pendapatan_hari_ini ?? 0)
	);

	onMount(async () => {
		if (!requireRole('admin')) return;
		const urlTab = new URLSearchParams(window.location.search).get('tab');
		if (urlTab && tabs.some((t) => t.key === urlTab)) {
			activeTab = urlTab;
		}
		await loadReport();
	});

	async function loadReport() {
		loading = true;
		error = '';
		try {
			let startVal = from;
			let endVal = to;
			if (startVal && endVal && startVal > endVal) {
				[startVal, endVal] = [endVal, startVal];
				from = startVal;
				to = endVal;
			}

			const params = new URLSearchParams();
			if (startVal && endVal) {
				params.append('from', startVal);
				params.append('to', endVal);
			}
			if (filterPoli) params.append('poli', filterPoli);
			if (searchKeyword.trim()) params.append('q', searchKeyword.trim());

			const qs = params.toString();
			const res = await api.get('/reports' + (qs ? '?' + qs : ''));
			report = res.data ?? res;
		} catch (e) {
			error = e.message || 'Gagal memuat laporan';
		} finally {
			loading = false;
		}
	}

	function fmtRp(n) {
		return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
	}

	function fmtDateShort(d) {
		try {
			return new Date(d).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
		} catch {
			return d;
		}
	}

	function calcPercent(val, list) {
		const totalAll = (list ?? []).reduce((acc, item) => acc + Number(item.total || 0), 0);
		if (!totalAll) return 0;
		return Math.round((Number(val || 0) / totalAll) * 100);
	}

	function debouncedLoadReport() {
		clearTimeout(debounceTimer);
		debounceTimer = setTimeout(() => loadReport(), 350);
	}

	function setTab(key) {
		activeTab = key;
		const url = new URL(window.location.href);
		url.searchParams.set('tab', key);
		history.replaceState(null, '', url.pathname + url.search);
	}

	function exportCsv() {
		if (!report) return;
		const rows = [
			['Kategori', 'Label', 'Nilai'],
			['Ringkasan', 'Total Pasien', report.dashboard?.total_pasien ?? 0],
			['Ringkasan', 'Total Dokter', report.dashboard?.total_dokter ?? 0],
			['Ringkasan', 'Kunjungan Hari Ini', report.dashboard?.kunjungan_hari_ini ?? 0],
			['Ringkasan', 'Pendapatan Ditampilkan', displayPendapatan],
			...(hasDateFilter
				? [
						['Periode', 'Kunjungan Periode', report.kunjungan_total ?? 0],
						['Periode', 'Pendapatan Periode', report.pendapatan_total ?? 0]
					]
				: []),
			...(report.kunjungan_per_poli_hari_ini ?? []).map((r) => ['Poli Hari Ini', r.poli, r.total ?? 0]),
			...(report.kunjungan_per_dokter ?? []).map((d) => ['Dokter', d.name, d.antrian_hari_ini ?? 0])
		];
		const csv = rows.map((r) => r.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(',')).join('\n');
		const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
		const url = URL.createObjectURL(blob);
		const a = document.createElement('a');
		a.href = url;
		a.download = `laporan-klinik-${new Date().toISOString().slice(0, 10)}.csv`;
		a.click();
		URL.revokeObjectURL(url);
	}
</script>

<div class="flex flex-wrap items-start justify-between gap-3">
	<div>
		<div class="flex items-center gap-2 text-sm text-gray-400">
			<LayoutDashboard class="h-4 w-4 text-teal-600" />
			<span>SistemKlinik</span>
		</div>
		<h1 class="text-xl font-bold text-gray-900">Laporan &amp; Statistik</h1>
		<p class="text-sm text-gray-500">Pantau kinerja klinik: kunjungan, antrian, pendapatan, dan stok resep.</p>
	</div>
	<div class="flex flex-wrap gap-2 print:hidden">
		<button
			type="button"
			onclick={loadReport}
			class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50"
		>
			<RefreshCw class="h-3.5 w-3.5" /> Muat Ulang
		</button>
	</div>
</div>

<!-- Filter -->
<div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm print:hidden">
	<div class="flex items-center gap-2">
		<CalendarDays class="h-4 w-4 text-gray-400" />
		<span class="text-xs text-gray-500">Periode</span>
	</div>
	<div class="flex gap-2">
		<input
			type="date"
			bind:value={from}
			onchange={loadReport}
			class="relative z-10 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-700"
		/>
		<input
			type="date"
			bind:value={to}
			onchange={loadReport}
			class="relative z-10 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-700"
		/>
	</div>
	<div class="ml-auto flex items-center gap-2">
		<Search class="h-4 w-4 text-gray-400" />
		<input
			bind:value={searchKeyword}
			oninput={debouncedLoadReport}
			placeholder="Cari poli/dokter..."
			class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs"
		/>
	</div>
	<button
		type="button"
		onclick={loadReport}
		class="inline-flex items-center gap-2 rounded-lg bg-teal-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-700"
	>
		<RefreshCw class="h-3.5 w-3.5" /> Filter
	</button>
	<button
		type="button"
		onclick={() => {
			from = '';
			to = '';
			filterPoli = '';
			searchKeyword = '';
			loadReport();
		}}
		class="inline-flex items-center gap-1 text-xs text-gray-400 hover:text-gray-600"
	>
		<X class="h-3.5 w-3.5" /> Reset
	</button>
</div>

{#if loading}
	<div class="mt-4 flex items-center justify-center py-12">
		<span class="h-8 w-8 animate-spin rounded-full border-2 border-teal-600 border-t-transparent"></span>
	</div>
{:else if error}
	<div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{error}</div>
{:else if report}
	<div class="mt-4">
		{#if hasDateFilter}
			<div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div class="rounded-xl border border-teal-200 bg-teal-50/60 p-4">
					<p class="text-xs font-medium text-teal-800">
						Kunjungan Periode ({report.period?.start ?? from} s/d {report.period?.end ?? to})
					</p>
					<p class="mt-1 text-2xl font-bold text-teal-900">{report.kunjungan_total ?? 0}</p>
				</div>
				<div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4">
					<p class="text-xs font-medium text-emerald-800">
						Pendapatan Lunas Periode ({report.period?.start ?? from} s/d {report.period?.end ?? to})
					</p>
					<p class="mt-1 text-2xl font-bold text-emerald-900">{fmtRp(report.pendapatan_total ?? 0)}</p>
				</div>
			</div>
		{/if}

		<!-- Tab Nav -->
		<div class="mb-4 flex flex-wrap gap-1 border-b border-slate-200 print:hidden">
			{#each tabs as t}
				{@const IconComp = t.icon}
				<button
					type="button"
					onclick={() => setTab(t.key)}
					class="flex items-center gap-2 rounded-t-lg px-4 py-2.5 text-sm font-medium {activeTab === t.key
						? 'border-b-2 border-teal-600 bg-teal-600 text-white'
						: 'border-transparent text-gray-500 hover:bg-white hover:text-gray-700'}"
				>
					<IconComp class="h-4 w-4" />
					{t.label}
				</button>
			{/each}
		</div>

		{#if activeTab === 'dashboard'}
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between">
						<div>
							<p class="text-xs font-medium text-gray-500">Total Pasien</p>
							<p class="mt-1 text-2xl font-bold text-gray-900">{report.dashboard?.total_pasien ?? 0}</p>
						</div>
						<div class="flex h-11 w-11 items-center justify-center rounded-xl bg-teal-50 text-teal-600 ring-1 ring-teal-100">
							<User class="h-5 w-5" />
						</div>
					</div>
					<p class="mt-1 text-xs text-gray-400">Terdaftar di sistem</p>
				</div>

				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between">
						<div>
							<p class="text-xs font-medium text-gray-500">Total Dokter</p>
							<p class="mt-1 text-2xl font-bold text-gray-900">{report.dashboard?.total_dokter ?? 0}</p>
						</div>
						<div class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-blue-600 ring-1 ring-blue-100">
							<Stethoscope class="h-5 w-5" />
						</div>
					</div>
					<p class="mt-1 text-xs text-gray-400">Aktif di klinik</p>
				</div>

				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between">
						<div>
							<p class="text-xs font-medium text-gray-500">Kunjungan Hari Ini</p>
							<p class="mt-1 text-2xl font-bold text-teal-600">{report.dashboard?.kunjungan_hari_ini ?? 0}</p>
						</div>
						<div class="flex h-11 w-11 items-center justify-center rounded-xl bg-amber-50 text-amber-600 ring-1 ring-amber-100">
							<Activity class="h-5 w-5" />
						</div>
					</div>
					<p class="mt-1 text-xs text-gray-400">{new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })}</p>
				</div>

				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="flex items-center justify-between">
						<div>
							<p class="text-xs font-medium text-gray-500">
								{hasDateFilter ? 'Pendapatan Periode' : 'Pendapatan Hari Ini'}
							</p>
							<p class="mt-1 text-2xl font-bold text-teal-600">{fmtRp(displayPendapatan)}</p>
						</div>
						<div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100">
							<DollarSign class="h-5 w-5" />
						</div>
					</div>
					<p class="mt-1 text-xs text-gray-400">
						{hasDateFilter ? `${from} s/d ${to}` : 'Pembayaran lunas hari ini'}
					</p>
				</div>
			</div>

			<div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="mb-3 flex items-center justify-between">
						<h2 class="flex items-center gap-2 text-sm font-bold text-gray-800">
							<Activity class="h-4 w-4 text-teal-600" /> Kunjungan 7 Hari Terakhir
						</h2>
						<span class="text-xs text-gray-400">
							Total: {(report.kunjungan_7_hari ?? []).reduce((a, r) => a + Number(r.total ?? 0), 0)}
						</span>
					</div>
					{#if !report.kunjungan_7_hari?.length}
						<p class="rounded-lg bg-gray-50 px-3 py-6 text-center text-sm text-gray-500">Belum ada data.</p>
					{:else}
						{@const maxDay = Math.max(...report.kunjungan_7_hari.map((r) => Number(r.total || 0)), 1)}
						<div class="space-y-3">
							{#each report.kunjungan_7_hari as row}
								<div class="flex items-center gap-3">
									<span class="w-28 shrink-0 text-xs text-gray-500">{fmtDateShort(row.visit_date)}</span>
									<div class="h-2.5 flex-1 overflow-hidden rounded-full bg-gray-100">
										<div class="h-full rounded-full bg-teal-600" style="width: {(Number(row.total || 0) / maxDay) * 100}%"></div>
									</div>
									<span class="w-8 text-right font-bold text-gray-800">{row.total}</span>
								</div>
							{/each}
						</div>
					{/if}
				</div>

				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<div class="mb-3 flex items-center justify-between">
						<h2 class="flex items-center gap-2 text-sm font-bold text-gray-800">
							<PieChart class="h-4 w-4 text-teal-600" /> Kunjungan per Poli Hari Ini
						</h2>
					</div>
					{#if !report.kunjungan_per_poli_hari_ini?.length}
						<p class="rounded-lg bg-gray-50 px-3 py-6 text-center text-sm text-gray-500">Belum ada kunjungan hari ini.</p>
					{:else}
						{@const maxPoli = Math.max(...report.kunjungan_per_poli_hari_ini.map((r) => Number(r.total || 0)), 1)}
						<div class="space-y-3">
							{#each report.kunjungan_per_poli_hari_ini as row}
								<div>
									<div class="mb-1 flex items-center justify-between text-sm">
										<span class="flex items-center gap-2 font-medium text-gray-700">
											<span class="h-2 w-2 rounded-full {poliColors[row.poli] ?? 'bg-gray-400'}"></span>
											{row.poli}
										</span>
										<span class="font-bold text-gray-800">{row.total}</span>
									</div>
									<div class="h-2 overflow-hidden rounded-full bg-gray-100">
										<div class="h-full rounded-full bg-slate-700" style="width: {(Number(row.total || 0) / maxPoli) * 100}%"></div>
									</div>
								</div>
							{/each}
						</div>
					{/if}
				</div>
			</div>

			<div class="mt-6 grid grid-cols-1 gap-4 xl:grid-cols-2">
				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
					<h2 class="mb-3 flex items-center gap-2 text-sm font-bold text-gray-800">
						<ClipboardList class="h-4 w-4 text-teal-600" /> Detail Laporan
					</h2>
					<div class="grid grid-cols-2 gap-3 text-sm">
						<div class="rounded-lg bg-gray-50 p-3">
							<p class="text-xs text-gray-500">Antrian Menunggu</p>
							<p class="text-lg font-bold text-amber-600">{report.dashboard?.antrian_menunggu ?? 0}</p>
						</div>
						<div class="rounded-lg bg-gray-50 p-3">
							<p class="text-xs text-gray-500">Pembayaran Tertunda</p>
							<p class="text-lg font-bold text-red-600">{report.dashboard?.pembayaran_tertunda ?? 0}</p>
						</div>
						<div class="rounded-lg bg-gray-50 p-3">
							<p class="text-xs text-gray-500">Resep Menunggu</p>
							<p class="text-lg font-bold text-amber-600">{report.dashboard?.resep_menunggu ?? 0}</p>
						</div>
						<div class="rounded-lg bg-gray-50 p-3">
							<p class="text-xs text-gray-500">Resep Selesai</p>
							<p class="text-lg font-bold text-emerald-600">{report.dashboard?.resep_selesai ?? 0}</p>
						</div>
					</div>
				</div>

				<div class="rounded-xl border border-slate-100 bg-white p-5 shadow-sm print:hidden">
					<div class="mb-3 flex items-center justify-between">
						<h2 class="flex items-center gap-2 text-sm font-bold text-gray-800">
							<Download class="h-4 w-4 text-teal-600" /> Aksi
						</h2>
					</div>
					<div class="space-y-2">
						<button
							type="button"
							onclick={exportCsv}
							class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50"
						>
							<FileSpreadsheet class="mr-2 inline h-3.5 w-3.5" /> Unduh CSV
						</button>
						<button
							type="button"
							onclick={() => window.print()}
							class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50"
						>
							<Printer class="mr-2 inline h-3.5 w-3.5" /> Cetak / PDF
						</button>
					</div>
				</div>
			</div>
		{/if}

		{#if activeTab === 'trending'}
			<div class="mt-2 rounded-xl border border-slate-100 bg-white p-5 shadow-sm">
				<h2 class="mb-3 flex items-center gap-2 text-sm font-bold text-gray-800">
					<TrendingUp class="h-4 w-4 text-teal-600" /> Jumlah Kunjungan Per Hari
				</h2>
				{#if !report.kunjungan_7_hari?.length}
					<p class="rounded-lg bg-gray-50 px-3 py-6 text-center text-sm text-gray-500">Belum ada data.</p>
				{:else}
					{@const maxTrend = Math.max(...report.kunjungan_7_hari.map((r) => Number(r.total || 0)), 1)}
					<div class="space-y-2">
						{#each report.kunjungan_7_hari as row}
							<div class="flex items-center gap-3">
								<span class="w-28 shrink-0 text-xs text-gray-500">{fmtDateShort(row.visit_date)}</span>
								<div class="h-3 flex-1 overflow-hidden rounded-full bg-gray-100">
									<div class="h-full rounded-full bg-teal-600" style="width: {(Number(row.total || 0) / maxTrend) * 100}%"></div>
								</div>
								<span class="w-8 text-right font-bold text-gray-800">{row.total}</span>
							</div>
						{/each}
					</div>
				{/if}
			</div>
		{/if}

		{#if activeTab === 'poli'}
			<div class="mt-2 overflow-x-auto rounded-xl border border-slate-100 bg-white shadow-sm">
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
								<td class="px-4 py-3 text-right text-xs text-gray-500">
									{calcPercent(row.total, report.kunjungan_per_poli_hari_ini)}%
								</td>
							</tr>
						{/each}
					</tbody>
				</table>
			</div>
		{/if}

		{#if activeTab === 'dokter'}
			<div class="mt-2 overflow-x-auto rounded-xl border border-slate-100 bg-white shadow-sm">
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
								<td class="px-4 py-3">
									<p class="font-medium text-gray-800">{d.name}</p>
									<p class="text-xs text-gray-500">{d.doctor_code} · {d.specialization}</p>
								</td>
								<td class="px-4 py-3 text-xs text-gray-600">{d.poli}</td>
								<td class="px-4 py-3 text-xs text-gray-500">{d.specialization}</td>
								<td class="px-4 py-3 text-right font-mono">{d.antrian_hari_ini}</td>
							</tr>
						{/each}
					</tbody>
				</table>
			</div>
		{/if}

		{#if activeTab === 'umum'}
			<div class="mt-2 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
				<div class="rounded-xl border bg-white p-4 shadow-sm">
					<Users class="h-5 w-5 text-teal-600" />
					<p class="mt-2 text-2xl font-bold text-gray-800">{report.dashboard?.total_pasien ?? 0}</p>
					<p class="text-xs text-gray-500">Total Pasien</p>
				</div>
				<div class="rounded-xl border bg-white p-4 shadow-sm">
					<Stethoscope class="h-5 w-5 text-blue-600" />
					<p class="mt-2 text-2xl font-bold text-gray-800">{report.dashboard?.total_dokter ?? 0}</p>
					<p class="text-xs text-gray-500">Total Dokter</p>
				</div>
				<div class="rounded-xl border bg-white p-4 shadow-sm">
					<Activity class="h-5 w-5 text-amber-600" />
					<p class="mt-2 text-2xl font-bold text-gray-800">{report.dashboard?.kunjungan_hari_ini ?? 0}</p>
					<p class="text-xs text-gray-500">Kunjungan Hari Ini</p>
				</div>
				<div class="rounded-xl border bg-white p-4 shadow-sm">
					<DollarSign class="h-5 w-5 text-emerald-600" />
					<p class="mt-2 text-2xl font-bold text-gray-800">{fmtRp(displayPendapatan)}</p>
					<p class="text-xs text-gray-500">
						{hasDateFilter ? `Pendapatan (${from} s/d ${to})` : 'Pendapatan Hari Ini'}
					</p>
				</div>
			</div>
		{/if}
	</div>
{/if}