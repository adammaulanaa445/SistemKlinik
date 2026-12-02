<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';

	const days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

	let schedules = $state([]);
	let staffOptions = $state([]);
	let loading = $state(true);
	let saving = $state(false);
	let errorMsg = $state('');
	let successMsg = $state('');
	let roleFilter = $state('all');
	let editingId = $state(null);

	let userId = $state('');
	let shiftName = $state('Shift Pagi');
	let dayOfWeek = $state('Senin');
	let startTime = $state('08:00');
	let endTime = $state('14:00');
	let notes = $state('');

	async function loadSchedules(filter = roleFilter) {
		loading = true;
		errorMsg = '';
		try {
			const query = filter && filter !== 'all' ? `?role=${encodeURIComponent(filter)}` : '';
			const res = await api.get(`/staff-schedules${query}`);
			schedules = Array.isArray(res?.data) ? res.data : [];
			staffOptions = Array.isArray(res?.staff_options) ? res.staff_options : [];
			if (!userId && staffOptions.length > 0) {
				userId = String(staffOptions[0].id);
			}
		} catch (err) {
			errorMsg = err?.message || 'Gagal memuat jadwal petugas & farmasi.';
		} finally {
			loading = false;
		}
	}

	function resetForm() {
		editingId = null;
		shiftName = 'Shift Pagi';
		dayOfWeek = 'Senin';
		startTime = '08:00';
		endTime = '14:00';
		notes = '';
		if (staffOptions.length > 0 && !userId) {
			userId = String(staffOptions[0].id);
		}
	}

	function startEdit(item) {
		editingId = item.id;
		userId = String(item.user_id);
		shiftName = item.shift_name || 'Shift Pagi';
		dayOfWeek = item.day_of_week;
		startTime = item.start_time;
		endTime = item.end_time;
		notes = item.notes || '';
		successMsg = '';
		errorMsg = '';
	}

	async function handleSubmit(e) {
		e.preventDefault();
		errorMsg = '';
		successMsg = '';
		if (!userId) {
			errorMsg = 'Pilih akun petugas atau farmasi terlebih dahulu.';
			return;
		}

		saving = true;
		try {
			const payload = {
				user_id: Number(userId),
				shift_name: shiftName,
				day_of_week: dayOfWeek,
				start_time: startTime,
				end_time: endTime,
				notes
			};

			if (editingId) {
				await api.put(`/staff-schedules/${editingId}`, payload);
				successMsg = 'Jadwal staf berhasil diperbarui.';
			} else {
				await api.post('/staff-schedules', payload);
				successMsg = 'Jadwal staf berhasil ditambahkan.';
			}
			resetForm();
			await loadSchedules(roleFilter);
		} catch (err) {
			errorMsg = err?.message || 'Gagal menyimpan jadwal staf.';
		} finally {
			saving = false;
		}
	}

	async function handleDelete(id) {
		errorMsg = '';
		successMsg = '';
		try {
			await api.delete(`/staff-schedules/${id}`);
			successMsg = 'Jadwal staf berhasil dihapus.';
			await loadSchedules(roleFilter);
		} catch (err) {
			errorMsg = err?.message || 'Gagal menghapus jadwal staf.';
		}
	}

	onMount(() => {
		loadSchedules();
	});
</script>

<div class="mt-8 space-y-4">
	<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
		<div class="mb-4">
			<h2 class="text-base font-bold text-slate-800">
				{editingId ? 'Edit Jadwal Petugas / Farmasi' : 'Tambah Jadwal Petugas & Farmasi'}
			</h2>
			<p class="text-xs text-slate-500">
				Atur shift kerja staf loket/petugas dan farmasi agar jadwal tugas mereka terlihat di dashboard masing-masing.
			</p>
		</div>

		{#if errorMsg}
			<div class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">{errorMsg}</div>
		{/if}
		{#if successMsg}
			<div class="mb-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800">{successMsg}</div>
		{/if}

		<form onsubmit={handleSubmit} class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
			<div>
				<label class="mb-1 block text-xs font-medium text-slate-600">Petugas / Farmasi *</label>
				<select
					bind:value={userId}
					class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700"
				>
					{#if staffOptions.length === 0}
						<option value="">Belum ada user petugas/farmasi</option>
					{:else}
						{#each staffOptions as u}
							<option value={String(u.id)}>
								{u.name} ({u.role === 'farmasi' ? 'Farmasi' : 'Petugas'})
							</option>
						{/each}
					{/if}
				</select>
			</div>

			<div>
				<label class="mb-1 block text-xs font-medium text-slate-600">Nama Shift</label>
				<input
					type="text"
					bind:value={shiftName}
					placeholder="Contoh: Shift Pagi / Shift Siang"
					class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700"
				/>
			</div>

			<div>
				<label class="mb-1 block text-xs font-medium text-slate-600">Hari *</label>
				<select
					bind:value={dayOfWeek}
					class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700"
				>
					{#each days as d}
						<option value={d}>{d}</option>
					{/each}
				</select>
			</div>

			<div>
				<label class="mb-1 block text-xs font-medium text-slate-600">Jam Mulai *</label>
				<input
					type="time"
					bind:value={startTime}
					class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700"
				/>
			</div>

			<div>
				<label class="mb-1 block text-xs font-medium text-slate-600">Jam Selesai *</label>
				<input
					type="time"
					bind:value={endTime}
					class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700"
				/>
			</div>

			<div>
				<label class="mb-1 block text-xs font-medium text-slate-600">Catatan</label>
				<input
					type="text"
					bind:value={notes}
					placeholder="Opsional (misal: Loket 1 / Apotek)"
					class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700"
				/>
			</div>

			<div class="flex items-center gap-2 sm:col-span-2 lg:col-span-3">
				<button
					type="submit"
					disabled={saving || staffOptions.length === 0}
					class="rounded-lg bg-teal-600 px-4 py-2 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-50"
				>
					{saving ? 'Menyimpan...' : editingId ? 'Simpan Perubahan' : 'Tambah Jadwal Staf'}
				</button>
				{#if editingId}
					<button
						type="button"
						onclick={resetForm}
						class="rounded-lg border border-slate-300 px-3.5 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50"
					>
						Batal
					</button>
				{/if}
			</div>
		</form>
	</div>

	<!-- Daftar Jadwal Staf -->
	<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
		<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
			<h3 class="text-sm font-bold text-slate-800">Daftar Jadwal Petugas &amp; Farmasi</h3>
			<div class="flex gap-1.5">
				{#each [
					{ key: 'all', label: 'Semua' },
					{ key: 'petugas', label: 'Petugas' },
					{ key: 'farmasi', label: 'Farmasi' }
				] as f}
					<button
						type="button"
						onclick={() => {
							roleFilter = f.key;
							loadSchedules(f.key);
						}}
						class="rounded-lg px-2.5 py-1 text-xs font-medium {roleFilter === f.key
							? 'bg-teal-600 text-white'
							: 'bg-slate-100 text-slate-600 hover:bg-slate-200'}"
					>
						{f.label}
					</button>
				{/each}
			</div>
		</div>

		{#if loading}
			<p class="text-sm text-slate-500">Memuat jadwal staf...</p>
		{:else if schedules.length === 0}
			<p class="rounded-lg bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">
				Belum ada jadwal petugas atau farmasi.
			</p>
		{:else}
			<div class="overflow-x-auto">
				<table class="w-full text-left text-sm">
					<thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
						<tr>
							<th class="py-2.5 pr-4">Nama</th>
							<th class="py-2.5 pr-4">Role</th>
							<th class="py-2.5 pr-4">Shift</th>
							<th class="py-2.5 pr-4">Hari</th>
							<th class="py-2.5 pr-4">Jam</th>
							<th class="py-2.5 text-right">Aksi</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-slate-100">
						{#each schedules as s}
							<tr>
								<td class="py-2.5 pr-4 font-medium text-slate-800">{s.staff_name}</td>
								<td class="py-2.5 pr-4">
									<span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
										{s.role === 'farmasi' ? 'Farmasi' : 'Petugas'}
									</span>
								</td>
								<td class="py-2.5 pr-4 text-slate-600">{s.shift_name}</td>
								<td class="py-2.5 pr-4 text-slate-700">{s.day_of_week}</td>
								<td class="py-2.5 pr-4 font-mono text-xs text-slate-700">{s.start_time} - {s.end_time}</td>
								<td class="py-2.5 text-right">
									<div class="inline-flex gap-1.5">
										<button
											type="button"
											onclick={() => startEdit(s)}
											class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
										>
											Edit
										</button>
										<button
											type="button"
											onclick={() => handleDelete(s.id)}
											class="rounded-lg border border-red-200 px-2.5 py-1 text-xs font-medium text-red-600 hover:bg-red-50"
										>
											Hapus
										</button>
									</div>
								</td>
							</tr>
						{/each}
					</tbody>
				</table>
			</div>
		{/if}
	</div>
</div>