<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';

	let messages = $state([]);
	let loading = $state(true);
	let errorMsg = $state('');
	let roleFilter = $state('all');

	const unreadCount = $derived(messages.filter((m) => !m.read).length);

	async function loadMessages(filter = roleFilter) {
		loading = true;
		errorMsg = '';
		try {
			const query = filter && filter !== 'all' ? `?role=${encodeURIComponent(filter)}` : '';
			const res = await api.get(`/admin-messages${query}`);
			messages = Array.isArray(res?.data) ? res.data : [];
		} catch (err) {
			errorMsg = err?.message || 'Gagal memuat pesan masuk.';
		} finally {
			loading = false;
		}
	}

	async function selectFilter(nextFilter) {
		roleFilter = nextFilter;
		await loadMessages(nextFilter);
	}

	async function markAsRead(id) {
		try {
			await api.patch(`/admin-messages/${id}/read`, {});
			messages = messages.map((m) => (m.id === id ? { ...m, read: true } : m));
		} catch (err) {
			errorMsg = err?.message || 'Gagal menandai pesan sebagai dibaca.';
		}
	}

	async function removeMessage(id) {
		try {
			await api.delete(`/admin-messages/${id}`);
			messages = messages.filter((m) => m.id !== id);
		} catch (err) {
			errorMsg = err?.message || 'Gagal menghapus pesan.';
		}
	}

	function fmtTime(iso) {
		if (!iso) return '-';
		try {
			return new Date(iso).toLocaleString('id-ID', {
				day: 'numeric',
				month: 'short',
				hour: '2-digit',
				minute: '2-digit'
			});
		} catch {
			return iso;
		}
	}

	onMount(() => {
		loadMessages();
	});
</script>

<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
	<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
		<div class="flex items-center gap-2">
			<h2 class="text-base font-semibold text-slate-800">Pesan Masuk dari Staf</h2>
			{#if unreadCount > 0}
				<span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
					{unreadCount} baru
				</span>
			{/if}
		</div>

		<div class="flex flex-wrap items-center gap-1.5">
			{#each [
				{ key: 'all', label: 'Semua' },
				{ key: 'petugas', label: 'Petugas' },
				{ key: 'farmasi', label: 'Farmasi' },
				{ key: 'dokter', label: 'Dokter' }
			] as f}
				<button
					type="button"
					onclick={() => selectFilter(f.key)}
					class="rounded-lg px-2.5 py-1 text-xs font-medium {roleFilter === f.key
						? 'bg-teal-600 text-white'
						: 'bg-slate-100 text-slate-600 hover:bg-slate-200'}"
				>
					{f.label}
				</button>
			{/each}
			<button
				type="button"
				onclick={() => loadMessages()}
				class="ml-1 text-xs font-medium text-teal-700 hover:underline"
			>
				Segarkan
			</button>
		</div>
	</div>

	{#if errorMsg}
		<div class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
			{errorMsg}
		</div>
	{/if}

	{#if loading}
		<p class="text-sm text-slate-500">Memuat pesan...</p>
	{:else if messages.length === 0}
		<p class="rounded-lg bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">
			Belum ada pesan masuk dari Petugas, Farmasi, maupun Dokter.
		</p>
	{:else}
		<div class="space-y-3">
			{#each messages as item}
				<div
					class="rounded-xl border p-4 {item.read
						? 'border-slate-200 bg-white'
						: 'border-teal-200 bg-teal-50/40'}"
				>
					<div class="flex flex-wrap items-start justify-between gap-2">
						<div>
							<div class="flex flex-wrap items-center gap-2">
								<span class="text-sm font-semibold text-slate-800">{item.sender_name}</span>
								<span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
									{item.sender_role}
								</span>
								{#if !item.read}
									<span class="rounded-full bg-teal-600 px-2 py-0.5 text-[10px] font-semibold text-white">
										Baru
									</span>
								{/if}
							</div>
							<p class="mt-1 text-xs font-medium text-teal-800">{item.subject}</p>
						</div>

						<span class="text-xs text-slate-400">{fmtTime(item.created_at)}</span>
					</div>

					<p class="mt-2 whitespace-pre-line text-sm text-slate-700">{item.message}</p>

					<div class="mt-3 flex items-center justify-end gap-2">
						{#if !item.read}
							<button
								type="button"
								onclick={() => markAsRead(item.id)}
								class="rounded-lg border border-teal-200 bg-white px-3 py-1 text-xs font-medium text-teal-700 hover:bg-teal-50"
							>
								Tandai Dibaca
							</button>
						{/if}
						<button
							type="button"
							onclick={() => removeMessage(item.id)}
							class="rounded-lg border border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-500 hover:bg-slate-50 hover:text-red-600"
						>
							Hapus
						</button>
					</div>
				</div>
			{/each}
		</div>
	{/if}
</div>