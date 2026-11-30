<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Akun Perusahaan Kargo - Portal Logistik Maritim</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
        }

        body {
            background-color: #050b14;
            background-image: 
                radial-gradient(circle at 15% 50%, rgba(6, 182, 212, 0.15), transparent 25%),
                radial-gradient(circle at 85% 30%, rgba(59, 130, 246, 0.18), transparent 30%),
                linear-gradient(135deg, rgba(5, 11, 20, 0.90) 0%, rgba(10, 25, 47, 0.85) 50%, rgba(2, 6, 23, 0.95) 100%),
                url('https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d?auto=format&fit=crop&w=2400&q=85');
            background-size: cover;
            background-position: center center;
            background-repeat: no-repeat;
            background-attachment: fixed;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #f1f5f9;
            padding: 1.5rem;
            position: relative;
            overflow-x: hidden;
        }

        body::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image: 
                linear-gradient(rgba(255, 255, 255, 0.02) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255, 255, 255, 0.02) 1px, transparent 1px);
            background-size: 60px 60px;
            pointer-events: none;
            z-index: 1;
        }

        .register-wrapper {
            position: relative;
            z-index: 10;
            width: 100%;
            max-width: 1040px;
            margin: auto;
        }

        .port-card {
            background: rgba(13, 23, 42, 0.82);
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 28px;
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.7),
                        0 0 50px rgba(6, 182, 212, 0.1);
            overflow: hidden;
        }

        .brand-font {
            font-family: 'Space Grotesk', sans-serif;
        }

        .input-port {
            background: rgba(15, 23, 42, 0.75);
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: #f8fafc;
            transition: all 0.2s ease;
        }

        .input-port:focus {
            background: rgba(15, 23, 42, 0.95);
            border-color: #06b6d4;
            box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.25);
            outline: none;
        }

        .btn-port-primary {
            background: linear-gradient(135deg, #0284c7 0%, #06b6d4 100%);
            color: #ffffff;
            font-weight: 700;
            border-radius: 14px;
            transition: all 0.25s ease;
            box-shadow: 0 10px 25px -5px rgba(6, 182, 212, 0.4);
        }

        .btn-port-primary:hover {
            background: linear-gradient(135deg, #0369a1 0%, #0891b2 100%);
            transform: translateY(-1px);
            box-shadow: 0 15px 30px -5px rgba(6, 182, 212, 0.5);
        }
    </style>
</head>
<body>

    <div class="register-wrapper">
        <div class="port-card grid grid-cols-1 lg:grid-cols-12">
            
            <!-- Left Panel: Maritime Port Branding & Atmosphere -->
            <div class="lg:col-span-5 p-8 sm:p-10 bg-gradient-to-br from-slate-950/90 via-slate-900/80 to-blue-950/60 flex flex-col justify-between border-b lg:border-b-0 lg:border-r border-slate-800/80 relative">
                <div>
                    <!-- Top Port Badge -->
                    <div class="flex items-center gap-3 mb-8">
                        <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-cyan-500 to-blue-600 flex items-center justify-center text-white shadow-lg shadow-cyan-500/30">
                            <!-- Container Ship / Anchor SVG Icon -->
                            <svg class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18m0-18c-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4-1.79-4-4-4zm-8 11a8 8 0 0016 0M4 14h2m12 0h2" />
                            </svg>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h1 class="text-2xl font-black text-white tracking-tight brand-font">Cargo<span class="text-cyan-400">Trace</span></h1>
                                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping" title="Sistem Aktif"></span>
                            </div>
                            <p class="text-[11px] font-semibold text-cyan-300 uppercase tracking-wider">Registrasi Akun Customer</p>
                        </div>
                    </div>

                    <!-- Port Terminal Narrative -->
                    <div class="space-y-4">
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-cyan-950/70 border border-cyan-800/60 text-cyan-300 text-xs font-semibold">
                            <span>🏢</span>
                            <span>Akses Khusus Pemilik Kargo</span>
                        </div>

                        <h2 class="text-2xl sm:text-3xl font-extrabold text-white leading-tight">
                            Daftarkan Perusahaan Anda ke Jaringan Logistik Global.
                        </h2>

                        <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                            Dapatkan portal visibilitas mandiri untuk melacak kontainer kargo, memantau rute pelayaran laut di peta Leaflet, serta menerima notifikasi keterlambatan (ETA) secara langsung.
                        </p>
                    </div>

                    <!-- Key Benefits -->
                    <div class="space-y-3 mt-8">
                        <div class="flex items-start gap-3 p-3 rounded-xl bg-slate-900/60 border border-slate-800">
                            <span class="text-cyan-400 text-base mt-0.5">🔒</span>
                            <div>
                                <h4 class="text-xs font-bold text-white">Isolasi Multi-Tenant Ketat</h4>
                                <p class="text-[11px] text-slate-400 mt-0.5">Data manifes, nilai barang, dan dokumen kargo Anda terisolasi aman dari perusahaan lain.</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 p-3 rounded-xl bg-slate-900/60 border border-slate-800">
                            <span class="text-emerald-400 text-base mt-0.5">📡</span>
                            <div>
                                <h4 class="text-xs font-bold text-white">Radar Pelacakan Kapal (AIS)</h4>
                                <p class="text-[11px] text-slate-400 mt-0.5">Pantau koordinat posisi, kecepatan (knots), dan perkiraan sandar kapal yang membawa barang Anda.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer link -->
                <div class="mt-8 pt-4 border-t border-slate-800/80 flex items-center justify-between text-xs text-slate-400">
                    <span>Enkripsi Kredensial SSL</span>
                    <a href="{{ route('login') }}" class="text-cyan-400 hover:text-cyan-300 font-semibold transition">
                        &larr; Sudah Ada Akun? Masuk
                    </a>
                </div>
            </div>

            <!-- Right Panel: Registration Form -->
            <div class="lg:col-span-7 p-8 sm:p-12 flex flex-col justify-center bg-slate-900/60">
                <div class="max-w-md w-full mx-auto">
                    
                    <!-- Header -->
                    <div class="mb-6">
                        <h3 class="text-2xl font-bold text-white tracking-tight">Buat Akun Perusahaan Baru</h3>
                        <p class="text-xs sm:text-sm text-slate-400 mt-1.5">
                            Isi formulir di bawah ini untuk mengaktifkan akun visibilitas kargo perusahaan Anda.
                        </p>
                    </div>

                    <!-- Validation Errors -->
                    @if($errors->any())
                        <div class="mb-5 p-3.5 rounded-xl bg-rose-950/80 border border-rose-600/60 text-rose-200 text-xs flex items-start gap-2.5">
                            <span class="text-base shrink-0">⚠️</span>
                            <div>
                                <div class="font-bold">Gagal Mendaftar:</div>
                                <ul class="list-disc list-inside mt-1 space-y-0.5">
                                    @foreach($errors->all() as $err)
                                        <li>{{ $err }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif

                    <form action="{{ route('register.post') }}" method="POST" class="space-y-4">
                        @csrf
                        
                        <!-- Nama Perusahaan -->
                        <div>
                            <label for="name" class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">
                                Nama Perusahaan / Customer <span class="text-rose-400">*</span>
                            </label>
                            <input type="text" id="name" name="name" 
                                   value="{{ old('name') }}" 
                                   required autofocus
                                   placeholder="Contoh: PT Samudera Logistik Nusantara"
                                   class="input-port w-full px-4 py-2.5 rounded-xl text-sm placeholder-slate-500">
                        </div>

                        <!-- Email -->
                        <div>
                            <label for="email" class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">
                                Alamat Email Resmi <span class="text-rose-400">*</span>
                            </label>
                            <input type="email" id="email" name="email" 
                                   value="{{ old('email') }}" 
                                   required
                                   placeholder="logistics@perusahaan.com"
                                   class="input-port w-full px-4 py-2.5 rounded-xl text-sm placeholder-slate-500">
                        </div>

                        <!-- Telepon / WhatsApp -->
                        <div>
                            <label for="phone" class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">
                                Nomor Telepon / WhatsApp Operasional
                            </label>
                            <input type="text" id="phone" name="phone" 
                                   value="{{ old('phone') }}" 
                                   placeholder="+62 812 3456 7890"
                                   class="input-port w-full px-4 py-2.5 rounded-xl text-sm placeholder-slate-500">
                        </div>

                        <!-- Kata Sandi & Konfirmasi -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="password" class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">
                                    Kata Sandi <span class="text-rose-400">*</span>
                                </label>
                                <input type="password" id="password" name="password" 
                                       required autocomplete="new-password"
                                       placeholder="Min. 8 karakter"
                                       class="input-port w-full px-4 py-2.5 rounded-xl text-sm placeholder-slate-500">
                            </div>
                            <div>
                                <label for="password_confirmation" class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">
                                    Ulangi Sandi <span class="text-rose-400">*</span>
                                </label>
                                <input type="password" id="password_confirmation" name="password_confirmation" 
                                       required autocomplete="new-password"
                                       placeholder="Ketik ulang sandi"
                                       class="input-port w-full px-4 py-2.5 rounded-xl text-sm placeholder-slate-500">
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <div class="pt-3">
                            <button type="submit" class="btn-port-primary w-full py-3.5 px-6 flex items-center justify-center gap-2 text-sm uppercase tracking-wider">
                                <span>Daftarkan Perusahaan & Masuk</span>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </button>
                        </div>
                    </form>

                    <!-- Back to Login Link -->
                    <div class="mt-6 pt-4 border-t border-slate-800/80 text-center text-xs text-slate-400">
                        Sudah memiliki akun terdaftar? 
                        <a href="{{ route('login') }}" class="text-cyan-400 hover:text-cyan-300 font-bold transition underline underline-offset-4 ml-1">
                            Masuk ke Portal Logistik &rarr;
                        </a>
                    </div>

                </div>
            </div>

        </div>
    </div>

</body>
</html>