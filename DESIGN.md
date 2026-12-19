# M21 Sales App Design System

## Design Direction
- **Style:** Calm Tactile Editorial (terinspirasi prinsip desain modular & aksesibel MyWisdom oleh Phenomenon Studio, mempertahankan identitas warna M21)
- **Audience:** Tim sales lapangan dan admin monitoring distribusi PT M21 Corporation
- **Dial:** `ENERGY 2 / RHYTHM 2 / MOTION 1`

## Core Principle
Antarmuka penjualan lapangan harus terasa tenang, lembut disentuh, lega bernapas, dan bebas kesan wireframe kaku. Kartu modular porcelain putih terangkat halus di atas kanvas linen hangat melalui elevasi ambien lembut dan sudut membulat proporsional, bukan kotak bergaris tebal berlapis.

## Palette & Contrast (WCAG 2.x Verified via contrast-check.py)
Active palette capped at **2 core brand colors + 1 accent + warm linen neutrals**:
- **Core Brand 1 (Deep Midnight Navy):** `#162B5B` (`primary`), `#1E3A8A` (`primaryLight`), `#0F1E42` (`primaryDark`), `#EEF2FA` (`primarySurface`). `#FFFFFF` on `#162B5B` = 13.72:1 (PASS AA). `#162B5B` on `#EEF2FA` = 12.23:1 (PASS AA). `#162B5B` on `#F3F1EC` = 12.15:1 (PASS AA).
- **Core Brand 2 (Warm Linen & Porcelain Neutrals):** `#F3F1EC` (`background` linen canvas), `#FFFFFF` (`surface` sculpted cards), `#F6F4EF` (`inputFill` soft wells & contextual metadata strips), `#EAE6DE` (`surfaceVariant` segmented track & muted wells), `#E5E1D8` (`border` whisper hairline), `#858179` (`controlBorder`, 3.88:1 on white, 3.53:1 on `#F6F4EF` PASS WCAG 1.4.11).
- **Deliberate Accent (Antique Bronze):** `#9A5B13` (`accent`, 5.41:1 on `#FFFFFF`, 5.04:1 on `#FDF6EB`), `#D97706` (`accentBright`, 4.31:1 non-text on `#162B5B`), `#FDF6EB` (`accentSurface`). Digunakan hemat sebagai motif garis tajuk, ring identitas profil, dan label permintaan diskon.
- **Typography Ink:** `#14171F` (`textPrimary`, 17.92:1 on white, 15.87:1 on `#F3F1EC`), `#4A505E` (`textSecondary`, 8.08:1 on white, 7.15:1 on `#F3F1EC`), `#545A68` (`textMuted`, 6.91:1 on white, 6.12:1 on `#F3F1EC`, 5.55:1 on `#EAE6DE`).
- **Semantic Status:**
  - `success`: `#0E6B47` on `#ECF7F1` (5.96:1 AA)
  - `danger`: `#B3261E` on `#FCEFEF` (5.83:1 AA)
  - `info`: `#155E75` on `#EDF7FA` (6.67:1 AA)

## Typography, Sculpted Radii & Elevation
- **Typeface:** `Plus Jakarta Sans` (Tokotype, Indonesia, OFL, dibundel lokal 100% offline di `assets/fonts/`). Dipilih karena karakter humanis-geometris hangat dan keterbacaan angka tinggi pada layar mobile lapangan, sekaligus menghindari font default generik.
- **Numbers:** Tabular figures (`FontFeature.tabularFigures()`) pada setiap nominal Rupiah, pengali item, dan koordinat GPS.
- **Seamless Canvas Header:** Halaman utama memakai `EditorialPageHeader` langsung di atas kanvas `#F3F1EC` dengan tombol aksi bulat putih (`44x44`), sehingga judul dan konten utama mendominasi layar tanpa blok AppBar kaku.
- **Radius Hierarchy:** Hero summary & bottom dock `24px`, modular cards `20px`, search bar & segmented track `16px`, CTA & form input `14px`, filter chip `12px`, inline status tag `8px`.
- **Soft Ambient Elevation:** `BoxShadow(color: Color(0x0D162B5B), blurRadius: 20, offset: Offset(0, 6))` hanya pada permukaan porcelain utama dan dock navigasi untuk memisahkan lapisan interaktif dari kanvas linen secara lembut.
- **Anti-Nested-Boxes:** Maksimal satu lapisan kartu per kelompok; strip konteks memakai fill linen lembut `#F6F4EF` tanpa border kotak bersarang.
