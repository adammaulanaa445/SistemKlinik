<script>
	import { onMount } from 'svelte';
	import { api } from '$lib/api.js';

	let polyclinics = $state([]);
	let loading = $state(true);

	const layananUtama = [
		{ nama: 'Pemeriksaan Umum', ikon: '🩺', bg: 'bg-teal-50', color: 'text-teal-600' },
		{ nama: 'Konsultasi Dokter', ikon: '👨‍⚕️', bg: 'bg-blue-50', color: 'text-blue-600' },
		{ nama: 'Laboratorium', ikon: '🧪', bg: 'bg-amber-50', color: 'text-amber-600' },
		{ nama: 'Farmasi', ikon: '💊', bg: 'bg-emerald-50', color: 'text-emerald-600' },
		{ nama: 'Rekam Medis', ikon: '📋', bg: 'bg-violet-50', color: 'text-violet-600' },
		{ nama: 'Jadwal Dokter', ikon: '📅', bg: 'bg-orange-50', color: 'text-orange-600' }
	];

	const poliIcons = ['🩺','🦷','👁️','🧠','❤️','👶','🦴','🧴'];
	const poliColors = [
		'bg-teal-100 text-teal-700',
		'bg-blue-100 text-blue-700',
		'bg-violet-100 text-violet-700',
		'bg-amber-100 text-amber-700',
		'bg-rose-100 text-rose-700',
		'bg-emerald-100 text-emerald-700',
		'bg-orange-100 text-orange-700',
		'bg-cyan-100 text-cyan-700'
	];

	onMount(async () => {
		try {
			const res = await api.get('/polyclinics');
			polyclinics = res.data;
		} finally {
			loading = false;
		}
	});
</script>

<!-- Hero teal dark -->
<section class="bg-[#0f3d3e] px-4 py-12 text-center text-white md:px-6 md:py-16">
	<div class="mx-auto max-w-6xl">
		<h1 class="text-3xl font-extrabold tracking-tight md:text-4xl">Layanan Kesehatan Lengkap</h1>
		<p class="mx-auto mt-3 max-w-2xl text-sm leading-relaxed text-teal-100/90 md:text-base">
			Kami menyediakan berbagai layanan kesehatan untuk kebutuhan Anda dan keluarga dengan tenaga profesional dan fasilitas modern.
		</p>
	</div>
</section>

<section class="mx-auto max-w-6xl px-4 pb-14 md:px-6">
	<div class="rounded-[24px] bg-white px-5 py-8 shadow-sm ring-1 ring-slate-100 md:px-8 md:py-10">
		<div class="flex items-center justify-between">
			<div>
				<h2 class="text-xl font-extrabold tracking-tight text-slate-900 md:text-2xl">Layanan Kami</h2>
				<p class="mt-1 text-sm text-slate-500">Pilih layanan yang Anda butuhkan</p>
			</div>
		</div>

		<div class="mt-8 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
			{#each layananUtama as layanan}
				<div class="flex flex-col items-center text-center">
					<div class="flex h-14 w-14 items-center justify-center rounded-full bg-teal-600 shadow-md shadow-teal-100 ring-4 ring-teal-50 md:h-20 md:w-20">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="h-7 w-7"><path d="M14.5 6.5a2.5 2.5 0 1 1-3.5 3.5L6 15v3h3l5-5a2.5 2.5 0 0 1 0-3.5z"/><path d="M13 7l3 3"/></svg>
					</div>
					<p class="mt-3 text-sm font-semibold leading-tight text-slate-800">{layanan.nama}<br/><span class="text-xs font-normal text-slate-500">{layanan.nama.split(' ')[0]}</span></p>
				</div>
			{/each}
		</div>

		<div class="mt-12">
			<div class="flex items-center justify-between">
				<div>
					<h2 class="text-lg font-bold text-slate-800">Poli Kami</h2>
					<p class="mt-1 text-sm text-slate-500">Tersedia berbagai poli spesialis</p>
				</div>
				<a href="/poli" class="hidden text-sm font-semibold text-teal-600 hover:text-teal-700 md:block">Lihat semua →</a>
			</div>

			{#if loading}
				<div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
					{#each Array(6) as _}
						<div class="h-36 animate-pulse rounded-2xl bg-slate-100"></div>
					{/each}
				</div>
			{:else if polyclinics.length === 0}
				<div class="mt-6 rounded-2xl border border-dashed border-slate-200 bg-slate-50 p-8 text-center text-sm text-slate-500">
					Belum ada data poli.
				</div>
			{:else}
				<div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
					{#each polyclinics as poli, i}
						<a href="/poli/{poli.id}" class="group flex flex-col rounded-2xl border border-slate-100 bg-white p-5 shadow-sm transition hover:border-teal-200 hover:shadow-md">
							<div class="flex items-start gap-4">
								<div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full text-lg font-bold shadow-sm {poliColors[i % poliColors.length]}">
									{poliIcons[i % poliIcons.length]}
								</div>
								<div class="min-w-0 flex-1">
									<h3 class="font-semibold text-slate-800 group-hover:text-teal-700">{poli.name}</h3>
									<p class="mt-1 line-clamp-2 text-sm leading-relaxed text-slate-500">{poli.description ?? 'Pelayanan poli spesialis dengan dokter berpengalaman.'}</p>
									<p class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-teal-50 px-2.5 py-1 text-xs font-medium text-teal-700">
										<span class="h-1.5 w-1.5 rounded-full bg-teal-500"></span>
										{poli.doctors_count ?? 0} dokter tersedia
									</p>
								</div>
							</div>
						</a>
					{/each}
				</div>
				<a href="/poli" class="mt-6 flex justify-center text-sm font-semibold text-teal-600 hover:text-teal-700 md:hidden">Lihat semua poli →</a>
			{/if}
		</div>
	</div>
</section>
