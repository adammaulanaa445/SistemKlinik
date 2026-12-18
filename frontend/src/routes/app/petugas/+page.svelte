<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';
	import { auth, requireRole } from '$lib/auth.svelte.js';
	import ContactAdminModal from '$lib/components/ContactAdminModal.svelte';

	let loading = $state(true);
	let actionId = $state(null);
	let payingId = $state(null);
	let error = $state('');
	let feedback = $state('');
	let queues = $state([]);
	let payments = $state([]);
	let methods = $state({});
	let mySchedules = $state([]);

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

	const formatRupiah = (val) =>
		new Intl.NumberFormat('id-ID', {
			style: 'currency',
			currency: 'IDR',
			minimumFractionDigits: 0
		}).format(Number(val) || 0);

	async function loadData() {
		error = '';
		try {
			const requests = [
				api.get('/queues/today'),
				api.get('/payments')
			];
			if (!isAdmin) {
				requests.push(api.get('/staff-schedules'));
			}

			const [qRes, pRes, sRes] = await Promise.all(requests);
			queues = Array.isArray(qRes?.data) ? qRes.data : Array.isArray(qRes) ? qRes : [];
			const list = Array.isArray(pRes?.data) ? pRes.data : Array.isArray(pRes) ? pRes : [];
			payments = list;
			if (!isAdmin) {
				mySchedules = Array.isArray(sRes?.data) ? sRes.data : [];
			}

			const nextMethods = { ...methods };
			for (const p of list) {
				if (!nextMethods[p.id]) nextMethods[p.id] = 'tunai';
			}
			methods = nextMethods;
		} catch (err) {
			error = err?.message || 'Gagal memuat data antrian dan pembayaran.';
		} finally {
			loading = false;
		}
	}

	async function handleCall(item) {
		if (!canOperate) return;
		feedback = '';
		error = '';
		actionId = item.id;
		try {
			await api.patch(`/queues/${item.id}/call`);
			feedback = `Pasien ${item.visit?.patient?.user?.name ?? item.patient_name ?? ''} (No. ${item.queue_number}) telah dipanggil.`;
			await loadData();
		} catch (err) {
			error = err?.message || 'Gagal memanggil pasien.';
		} finally {
			actionId = null;
		}
	}

	async function handlePay(payment) {
		if (!canOperate) return;
		feedback = '';
		error = '';
		payingId = payment.id;
		const method = methods[payment.id] || 'tunai';

		try {
			if (method === 'tunai') {
				await api.patch(`/payments/${payment.id}/pay`, { method: 'tunai' });
				feedback = `Pembayaran ${payment.invoice_number ?? payment.payment_code ?? ''} (TUNAI) berhasil dicatat sebagai lunas.`;
				await loadData();
				payingId = null;
				return;
			}

			if (typeof window === 'undefined' || !window.snap) {
				throw new Error('Midtrans Snap belum termuat. Cek PUBLIC_MIDTRANS_CLIENT_KEY dan koneksi skrip Snap.');
			}

			const tokenRes = await api.post(`/payments/${payment.id}/snap-token`, { method });
			const snapToken = tokenRes?.snap_token;
			const orderId = tokenRes?.order_id;

			if (!snapToken) {
				throw new Error('Snap token tidak diterima dari server.');
			}

			window.snap.pay(snapToken, {
				onSuccess: async () => {
					await api.patch(`/payments/${payment.id}/midtrans-confirm`, {
						method,
						order_id: orderId
					});
					feedback = `Pembayaran ${payment.invoice_number ?? ''} via ${method.toUpperCase()} berhasil dan status sudah lunas.`;
					await loadData();
					payingId = null;
				},
				onPending: async () => {
					feedback = `Transaksi ${payment.invoice_number ?? ''} (${method.toUpperCase()}) menunggu penyelesaian pembayaran di Midtrans.`;
					payingId = null;
				},
				onError: () => {
					error = `Pembayaran ${method.toUpperCase()} melalui Midtrans gagal diproses.`;
					payingId = null;
				},
				onClose: () => {
					feedback = 'Popup pembayaran Midtrans ditutup sebelum selesai.';
					payingId = null;
				}
			});
		} catch (err) {
			error = err?.message || 'Gagal memproses pembayaran.';
			payingId = null;
		}
	}

	onMount(async () => {
		if (!requireRole('petugas', 'admin')) return;
		await loadData();
	});
</script>

<div class="space-y-6">
	<div class="flex flex-wrap items-center justify-between gap-4">
		<div>
			<h1 class="text-2xl font-bold text-slate-900">Dashboard Petugas</h1>
			<p class="mt-1 text-sm text-slate-500">
				{isAdmin
					? 'Mode pantau antrian dan pembayaran klinik hari ini.'
					: 'Kelola antrian, pendaftaran pasien, dan pembayaran klinik hari ini.'}
			</p>
		</div>
		<div class="flex flex-wrap gap-2">
			{#if !isAdmin}
				<ContactAdminModal roleName="Petugas" />
				{#if canOperate}
					<a
						href="/app/petugas/pendaftaran"
						class="rounded-lg bg-teal-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-teal-700"
					>
						+ Pendaftaran Pasien
					</a>
				{/if}
				<a
					href="/app/petugas/cari-pasien"
					class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
				>
					Cari Pasien
				</a>
			{/if}
		</div>
	</div>

	{#if isAdmin}
		<div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-800">
			Mode Pantau Administrator: Pendaftaran pasien, pemanggilan antrian, dan proses pembayaran dilakukan oleh Petugas.
		</div>
	{:else if !loading && !isOnDuty}
		<div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-xs font-medium text-amber-900">
			Di luar jadwal shift Anda: Aksi pendaftaran pasien, pemanggilan antrian, dan pembayaran dikunci hingga jadwal shift aktif.
		</div>
	{/if}

	<!-- Jadwal Tugas Saya di atas -->
	{#if !isAdmin}
		<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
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

	<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
		<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
			<p class="text-xs font-medium text-slate-500">Total Antrian Hari Ini</p>
			<p class="mt-1 text-2xl font-bold text-teal-700">{loading ? '...' : queues.length}</p>
		</div>
		<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
			<p class="text-xs font-medium text-slate-500">Tagihan Belum Bayar</p>
			<p class="mt-1 text-2xl font-bold text-amber-600">
				{loading ? '...' : payments.filter((p) => p.status !== 'lunas').length}
			</p>
		</div>
		<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
			<p class="text-xs font-medium text-slate-500">Status Sistem</p>
			<p class="mt-1 text-sm font-semibold text-emerald-600">Aktif</p>
		</div>
	</div>

	{#if feedback}
		<div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
			{feedback}
		</div>
	{/if}

	{#if error}
		<div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
			{error}
		</div>
	{/if}

	<!-- Antrian Hari Ini -->
	<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
		<div class="mb-4 flex items-center justify-between">
			<h2 class="text-base font-semibold text-slate-800">Antrian Hari Ini</h2>
			<a href="/app/petugas/pasien" class="text-sm font-medium text-teal-700 hover:underline">
				Lihat Semua Pasien
			</a>
		</div>

		{#if loading}
			<p class="text-sm text-slate-500">Memuat data antrian...</p>
		{:else if queues.length === 0}
			<p class="text-sm text-slate-500">Belum ada antrian terdaftar untuk hari ini.</p>
		{:else}
			<div class="overflow-x-auto">
				<table class="w-full text-left text-sm">
					<thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
						<tr>
							<th class="py-2.5 pr-4">No. Antrian</th>
							<th class="py-2.5 pr-4">Nama Pasien</th>
							<th class="py-2.5 pr-4">Poli</th>
							<th class="py-2.5 pr-4">Status</th>
							<th class="py-2.5 text-right">Aksi</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-slate-100">
						{#each queues as item}
							<tr>
								<td class="py-3 pr-4 font-semibold text-teal-700">{item.queue_number ?? '-'}</td>
								<td class="py-3 pr-4 text-slate-800">{item.visit?.patient?.user?.name ?? item.patient_name ?? '-'}</td>
								<td class="py-3 pr-4 text-slate-600">{item.visit?.polyclinic?.name ?? item.polyclinic_name ?? '-'}</td>
								<td class="py-3 pr-4 text-slate-700">{item.status ?? 'menunggu'}</td>
								<td class="py-3 text-right">
									{#if canOperate && (item.status ?? 'menunggu') === 'menunggu'}
										<button
											type="button"
											disabled={actionId === item.id}
											onclick={() => handleCall(item)}
											class="rounded-lg bg-teal-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-teal-700 disabled:opacity-50"
										>
											{actionId === item.id ? 'Memanggil...' : 'Panggil'}
										</button>
									{:else}
										<span class="text-xs text-slate-400">
											{isAdmin ? 'Pantau saja' : !isOnDuty ? 'Di luar jadwal' : '-'}
										</span>
									{/if}
								</td>
							</tr>
						{/each}
					</tbody>
				</table>
			</div>
		{/if}
	</div>

	<!-- Pembayaran & Pengambilan Obat -->
	<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
		<div class="mb-4 flex items-center justify-between">
			<h2 class="text-base font-semibold text-slate-800">Pembayaran &amp; Pengambilan Obat</h2>
		</div>

		{#if loading}
			<p class="text-sm text-slate-500">Memuat data pembayaran...</p>
		{:else if payments.length === 0}
			<p class="text-sm text-slate-500">Belum ada tagihan yang siap dibayar.</p>
		{:else}
			<div class="overflow-x-auto">
				<table class="w-full text-left text-sm">
					<thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
						<tr>
							<th class="py-2.5 pr-4">Invoice</th>
							<th class="py-2.5 pr-4">Nama Pasien</th>
							<th class="py-2.5 pr-4">Poli</th>
							<th class="py-2.5 pr-4">Total</th>
							<th class="py-2.5 pr-4">Status</th>
							<th class="py-2.5 text-right">Pembayaran</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-slate-100">
						{#each payments as pay}
							<tr>
								<td class="py-3 pr-4 font-medium text-slate-800">{pay.invoice_number ?? pay.payment_code ?? `#${pay.id}`}</td>
								<td class="py-3 pr-4 text-slate-800">{pay.visit?.patient?.user?.name ?? '-'}</td>
								<td class="py-3 pr-4 text-slate-600">{pay.visit?.polyclinic?.name ?? '-'}</td>
								<td class="py-3 pr-4 font-semibold text-slate-900">
									{formatRupiah(pay.amount)}
									{#if pay.coverage === 'bpjs'}
										<span class="block text-xs font-normal text-sky-700">
											BPJS menanggung {formatRupiah(pay.covered_amount)}
										</span>
									{/if}
								</td>
								<td class="py-3 pr-4">
									{#if pay.coverage === 'bpjs'}
										<span class="rounded-full bg-sky-100 px-2.5 py-1 text-xs font-medium text-sky-800">
											Ditanggung BPJS
										</span>
									{:else if pay.status === 'lunas'}
										<span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700">
											Lunas ({pay.method ?? '-'})
										</span>
									{:else}
										<span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-800">
											Belum Bayar
										</span>
									{/if}
								</td>
								<td class="py-3 text-right">
									{#if canOperate && pay.status !== 'lunas'}
										<div class="inline-flex items-center justify-end gap-2">
											<select
												bind:value={methods[pay.id]}
												class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs text-slate-700"
											>
												<option value="tunai">Tunai</option>
												<option value="transfer">Transfer</option>
												<option value="qris">QRIS</option>
											</select>
											<button
												type="button"
												disabled={payingId === pay.id}
												onclick={() => handlePay(pay)}
												class="rounded-lg bg-teal-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-teal-700 disabled:opacity-50"
											>
												{payingId === pay.id ? 'Memproses...' : 'Bayar'}
											</button>
										</div>
									{:else}
										<span class="text-xs text-slate-400">
											{pay.status === 'lunas' ? 'Selesai' : isAdmin ? 'Pantau saja' : 'Di luar jadwal'}
										</span>
									{/if}
								</td>
							</tr>
						{/each}
					</tbody>
				</table>
			</div>
		{/if}
	</div>
</div>