export interface AboutTeamMember {
    id: string;
    name: string;
    role: string;
    photoUrl: string | null;
}

export const ABOUT_HERO = {
    title: 'Tentang Koperasi Usaha Persaudaraan Muslimah Kota Bogor',
    subtitle:
        'Mengenal lebih dekat perjalanan, tujuan, serta para penggerak di balik layanan kuliner halal dan kebutuhan harian Kossuma Bogor.',
    imageUrl: null as string | null,
    imageAlt: 'Dokumentasi kegiatan dan gerai Kossuma Bogor',
};

export const ABOUT_HISTORY = {
    heading: 'Sejarah Kami',
    paragraphs: [
        'Kossuma Kota Bogor berawal dari perkumpulan anggota Persaudaraan Muslimah yang memiliki kepedulian terhadap kemandirian ekonomi keluarga serta ketersediaan pangan halal yang terjaga kebersihannya. Pada awalnya, kegiatan usaha berjalan secara sederhana melalui pemesanan antaranggota dan bazar pekanan di lingkungan sekitar Kota Bogor.',
        'Seiring meningkatnya kepercayaan masyarakat terhadap kualitas olahan dapur anggota, mulai dari lauk siap masak, frozen food tanpa pengawet, hingga kue basah tradisional, kebutuhan akan pengelolaan yang lebih tertata pun semakin mendesak. Dari sinilah dibentuk koperasi resmi sebagai wadah bersama untuk menjaga standar mutu, takaran, dan kehalalan bahan baku.',
        'Dalam perkembangannya, koperasi ini tidak hanya menjadi tempat memasarkan produk olahan anggota, tetapi juga ruang pendampingan pengemasan, pengelolaan stok, dan pencatatan usaha yang transparan. Setiap produk yang masuk melalui proses pemeriksaan kebersihan dan uji rasa agar pelanggan memperoleh mutu yang seragam.',
        'Kini, melalui layanan belanja daring terpadu, pelanggan di wilayah Kota Bogor dan sekitarnya dapat memesan beragam kebutuhan dapur dalam satu paket secara praktis, baik diantar langsung maupun diambil di gerai koperasi.',
    ],
};

export const ABOUT_VISION_MISSION = {
    vision: 'Menjadi koperasi pangan halal yang amanah, mandiri, dan terpercaya bagi keluarga di Kota Bogor serta menjadi penggerak kesejahteraan ekonomi anggota.',
    missions: [
        'Menyediakan produk kuliner dan olahan beku yang terjamin kehalalan bahan, kebersihan pengolahan, serta kelezatan rasanya.',
        'Memberdayakan usaha kuliner anggota melalui pendampingan mutu, pengemasan yang rapi, dan distribusi yang terarah.',
        'Menghadirkan pengalaman belanja yang sederhana, jujur, dan nyaman dengan layanan pengiriman cepat serta komunikasi yang ramah.',
        'Menjalankan tata kelola koperasi yang tertib, transparan, dan berkesinambungan demi kemaslahatan anggota dan pelanggan.',
    ],
};

export const ABOUT_TEAM: AboutTeamMember[] = [
    {
        id: 'pengurus-1',
        name: 'Nama 1',
        role: 'Ketua',
        photoUrl: null,
    },
    {
        id: 'pengurus-2',
        name: 'Nama 2',
        role: 'Sekretaris',
        photoUrl: null,
    },
    {
        id: 'pengurus-3',
        name: 'Nama 3',
        role: 'Bendahara',
        photoUrl: null,
    },
    {
        id: 'pengurus-4',
        name: 'Nama 4',
        role: 'Pengawas',
        photoUrl: null,
    },
];
