<script>
	import { api } from '$lib/api.js';

	let { roleName = 'Staf' } = $props();

	let open = $state(false);
	let subject = $state('');
	let message = $state('');
	let sending = $state(false);
	let sentNotice = $state('');
	let errorNotice = $state('');

	async function sendToAdmin(e) {
		e.preventDefault();
		errorNotice = '';
		sentNotice = '';

		if (!message.trim()) {
			errorNotice = 'Detail pesan tidak boleh kosong.';
			return;
		}

		sending = true;
		try {
			await api.post('/admin-messages', {
				subject: subject || 'Bantuan Sistem',
				message: message.trim(),
				role_name: roleName
			});

			subject = '';
			message = '';
			sentNotice = 'Pesan berhasil dikirim ke Dashboard Admin.';
			setTimeout(() => {
				sentNotice = '';
				open = false;
			}, 1000);
		} catch (err) {
			errorNotice = err?.message || 'Gagal mengirim pesan ke server.';
		} finally {
			sending = false;
		}
	}
</script>

<button
	type="button"
	onclick={() => {
		sentNotice = '';
		errorNotice = '';
		open = true;
	}}
	class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
>
	<span>💬</span> Hubungi Admin
</button>

{#if open}
	<div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
		<div class="w-full max-w-md rounded-2xl border bg-white p-5 shadow-xl">
			<div class="flex items-center justify-between border-b pb-3">
				<div>
					<h3 class="text-base font-bold text-slate-800">Hubungi Administrator</h3>
					<p class="text-xs text-slate-500">Pesan tersimpan di server dan muncul di Dashboard Admin.</p>
				</div>
				<button
					type="button"
					onclick={() => (open = false)}
					class="text-sm text-slate-400 hover:text-slate-700"
				>
					✕
				</button>
			</div>

			{#if sentNotice}
				<div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800">
					{sentNotice}
				</div>
			{/if}

			{#if errorNotice}
				<div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
					{errorNotice}
				</div>
			{/if}

			<form onsubmit={sendToAdmin} class="mt-4 space-y-3">
				<div>
					<label class="mb-1 block text-xs font-medium text-slate-600">Keperluan</label>
					<select
						bind:value={subject}
						class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700"
					>
						<option value="">Pilih keperluan...</option>
						<option value="Perubahan Jadwal Praktik">Perubahan Jadwal Praktik</option>
						<option value="Koreksi Data Pasien / Master">Koreksi Data Pasien / Master</option>
						<option value="Kendala Antrian / Pembayaran / Resep">Kendala Antrian / Pembayaran / Resep</option>
						<option value="Lainnya">Lainnya</option>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-xs font-medium text-slate-600">Detail Pesan</label>
					<textarea
						rows="3"
						bind:value={message}
						placeholder="Tuliskan detail kendala atau data yang perlu dibantu admin..."
						class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700"
					></textarea>
				</div>

				<div class="mt-5 flex items-center justify-end gap-2">
					<button
						type="button"
						onclick={() => (open = false)}
						class="rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
					>
						Batal
					</button>
					<button
						type="submit"
						disabled={sending || !message.trim()}
						class="rounded-xl bg-teal-600 px-4 py-2 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-50"
					>
						{sending ? 'Mengirim...' : 'Kirim ke Admin'}
					</button>
				</div>
			</form>
		</div>
	</div>
{/if}