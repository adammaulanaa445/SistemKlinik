<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';

	let schedules = $state([]);
	let loading = $state(true);

	onMount(async () => {
		try {
			const res = await api.get('/staff-schedules');
			schedules = Array.isArray(res?.data) ? res.data : [];
		} catch {
			schedules = [];
		} finally {
			loading = false;
		}
	});
</script>

<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
	<h2 class="mb-3 text-base font-semibold text-slate-800">Jadwal Tugas Saya</h2>

	{#if loading}
		<p class="text-sm text-slate-500">Memuat jadwal...</p>
	{:else if schedules.length === 0}
		<p class="text-sm text-slate-500">Belum ada jadwal shift yang diatur oleh Admin.</p>
	{:else}
		<div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
			{#each schedules as s}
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