import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/location_helper.dart';
import '../../../providers/store_provider.dart';
import '../../widgets/app_ui_components.dart';
import 'map_location_picker_screen.dart';

class AddStoreScreen extends StatefulWidget {
  final Future<Position?> Function()? positionFetcher;
  final Future<String?> Function(double lat, double lon)? mapReverseGeocode;
  final Future<List<MapSearchResult>> Function(String query)? mapPlaceSearch;
  final TileProvider? mapTileProvider;

  const AddStoreScreen({
    super.key,
    this.positionFetcher,
    this.mapReverseGeocode,
    this.mapPlaceSearch,
    this.mapTileProvider,
  });

  /// Menggabungkan alamat hasil peta/manual dengan detail nomor bangunan, RT/RW, atau patokan.
  static String composeFullAddress(String baseAddress, String detail) {
    final base = baseAddress.trim();
    final extra = detail.trim();
    if (extra.isEmpty) return base;
    if (base.isEmpty) return extra;
    if (base.toLowerCase().contains(extra.toLowerCase())) return base;

    final firstComma = base.indexOf(',');
    if (firstComma != -1) {
      final head = base.substring(0, firstComma).trim();
      final tail = base.substring(firstComma + 1).trim();
      if (head.isNotEmpty && tail.isNotEmpty) {
        return '$head, $extra, $tail';
      }
    }
    return '$base, $extra';
  }

  @override
  State<AddStoreScreen> createState() => _AddStoreScreenState();
}

class _AddStoreScreenState extends State<AddStoreScreen> {
  final _formKey = GlobalKey<FormState>();
  final _storeNameController = TextEditingController();
  final _ownerNameController = TextEditingController();
  final _phoneController = TextEditingController();
  final _addressController = TextEditingController();
  final _addressDetailController = TextEditingController();
  final _latController = TextEditingController();
  final _longController = TextEditingController();

  static const List<String> _scheduleOptions = [
    'SENIN 13',
    'SELASA 13',
    'RABU 13',
    'KAMIS 13',
    'JUMAT 13',
    'SABTU 13',
    'SENIN 24',
    'SELASA 24',
    'RABU 24',
    'KAMIS 24',
    'JUMAT 24',
    'SABTU 24',
  ];

  File? _selectedImage;
  final ImagePicker _picker = ImagePicker();
  bool _isGettingLocation = false;
  String? _locationSourceTag;
  String? _selectedSchedule;

  @override
  void initState() {
    super.initState();
    _selectedSchedule = context.read<StoreProvider>().scheduleMeta?.scheduleCode;
    _fetchCurrentLocation(fillAddress: false);
  }

  @override
  void dispose() {
    _storeNameController.dispose();
    _ownerNameController.dispose();
    _phoneController.dispose();
    _addressController.dispose();
    _addressDetailController.dispose();
    _latController.dispose();
    _longController.dispose();
    super.dispose();
  }

  Future<void> _fetchCurrentLocation({bool fillAddress = true}) async {
    setState(() => _isGettingLocation = true);
    final pos = await (widget.positionFetcher ?? LocationHelper.getCurrentPosition)();
    if (!mounted) return;

    final double lat;
    final double lon;
    final bool hasRealGps = pos != null;
    if (pos != null) {
      lat = pos.latitude;
      lon = pos.longitude;
    } else {
      // Fallback koordinat default D.I. Yogyakarta bila GPS belum mendapat kunci
      lat = -7.7956000;
      lon = 110.3695000;
    }

    _latController.text = lat.toStringAsFixed(7);
    _longController.text = lon.toStringAsFixed(7);

    String? resolvedAddress;
    if (fillAddress) {
      final resolver = widget.mapReverseGeocode ?? MapLocationPickerScreen.reverseGeocodeAddress;
      resolvedAddress = await resolver(lat, lon);
      if (!mounted) return;
    }

    setState(() {
      _isGettingLocation = false;
      if (fillAddress && resolvedAddress != null && resolvedAddress.trim().isNotEmpty) {
        _addressController.text = resolvedAddress.trim();
        _locationSourceTag = hasRealGps
            ? 'Alamat & GPS diisi otomatis (dapat diubah)'
            : 'Alamat diisi dari titik default (GPS belum terkunci)';
      } else if (fillAddress) {
        _locationSourceTag = 'Koordinat GPS diterapkan (lengkapi alamat secara manual)';
      }
    });

    if (fillAddress && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            (resolvedAddress != null && resolvedAddress.trim().isNotEmpty)
                ? 'Lokasi GPS dan alamat lengkap berhasil diisi otomatis.'
                : 'Koordinat GPS berhasil diambil. Alamat tidak dapat dimuat otomatis (cek internet) atau lengkapi manual.',
          ),
          backgroundColor: (resolvedAddress != null && resolvedAddress.trim().isNotEmpty)
              ? AppColors.success
              : AppColors.warning,
        ),
      );
    }
  }

  Future<void> _openMapPicker() async {
    final initialLat = double.tryParse(_latController.text.trim()) ?? -7.7956000;
    final initialLong = double.tryParse(_longController.text.trim()) ?? 110.3695000;

    final picked = await Navigator.of(context).push<MapPickedLocation>(
      MaterialPageRoute(
        builder: (_) => MapLocationPickerScreen(
          initialLatitude: initialLat,
          initialLongitude: initialLong,
          reverseGeocode: widget.mapReverseGeocode,
          placeSearch: widget.mapPlaceSearch,
          tileProvider: widget.mapTileProvider,
        ),
      ),
    );

    if (picked == null || !mounted) return;

    setState(() {
      _latController.text = picked.latitude.toStringAsFixed(7);
      _longController.text = picked.longitude.toStringAsFixed(7);
      if (picked.address != null && picked.address!.trim().isNotEmpty) {
        _addressController.text = picked.address!.trim();
      }
      _locationSourceTag = 'Titik dipilih melalui peta (alamat dapat disesuaikan)';
    });

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          (picked.address != null && picked.address!.trim().isNotEmpty)
              ? 'Titik peta dan alamat toko berhasil diterapkan.'
              : 'Titik peta diterapkan. Lengkapi alamat toko secara manual.',
        ),
        backgroundColor: AppColors.success,
      ),
    );
  }

  Future<void> _pickImage(ImageSource source) async {
    try {
      final XFile? pickedFile = await _picker.pickImage(
        source: source,
        maxWidth: 1024,
        maxHeight: 1024,
        imageQuality: 68,
      );
      if (pickedFile != null && mounted) {
        setState(() {
          _selectedImage = File(pickedFile.path);
        });
      }
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Gagal mengambil foto: $e'),
          backgroundColor: AppColors.danger,
        ),
      );
    }
  }

  void _openImageSourceSheet() {
    showModalBottomSheet(
      context: context,
      builder: (ctx) => SafeArea(
        child: Wrap(
          children: [
            ListTile(
              leading: const Icon(Icons.camera_alt),
              title: const Text('Ambil dari Kamera Langsung'),
              onTap: () {
                Navigator.pop(ctx);
                _pickImage(ImageSource.camera);
              },
            ),
            ListTile(
              leading: const Icon(Icons.photo_library),
              title: const Text('Pilih dari Galeri'),
              onTap: () {
                Navigator.pop(ctx);
                _pickImage(ImageSource.gallery);
              },
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _handleSubmit() async {
    if (!_formKey.currentState!.validate()) return;

    final lat = double.tryParse(_latController.text.trim()) ?? 0.0;
    final long = double.tryParse(_longController.text.trim()) ?? 0.0;

    final storeProvider = context.read<StoreProvider>();
    final success = await storeProvider.registerStore(
      storeName: _storeNameController.text.trim(),
      ownerName: _ownerNameController.text.trim(),
      phoneNumber: _phoneController.text.trim(),
      address: AddStoreScreen.composeFullAddress(
        _addressController.text,
        _addressDetailController.text,
      ),
      latitude: lat,
      longitude: long,
      visitSchedule: _selectedSchedule,
      storeImage: _selectedImage,
    );

    if (!mounted) return;

    if (success) {
      final created = storeProvider.lastRegisteredStore;
      final createdCode = created?.storeCode;
      final createdSchedule = created?.visitSchedule;
      final details = [
        if (createdCode != null && createdCode.isNotEmpty) createdCode,
        if (createdSchedule != null && createdSchedule.isNotEmpty) createdSchedule,
      ].join(' - ');
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            details.isNotEmpty
                ? 'Toko baru berhasil didaftarkan ($details) dan siap dikunjungi hari ini.'
                : 'Toko baru berhasil didaftarkan dan siap dikunjungi hari ini.',
          ),
          backgroundColor: AppColors.success,
        ),
      );
      Navigator.of(context).pop();
    } else {
      showDialog(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Row(
            children: [
              Icon(Icons.warning_amber_rounded, color: AppColors.danger),
              SizedBox(width: 8),
              Expanded(child: Text('Pendaftaran Gagal')),
            ],
          ),
          content: Text(storeProvider.errorMessage ?? 'Gagal menyimpan data toko.'),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(ctx).pop(),
              child: const Text('OK'),
            ),
          ],
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final storeProvider = context.watch<StoreProvider>();

    return Scaffold(
      appBar: AppBar(
        title: const Text('Pendaftaran Toko Baru'),
      ),
      body: SingleChildScrollView(
        child: ResponsiveConstrainedBody(
          maxWidth: 620,
          padding: const EdgeInsets.all(20),
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  '1. Foto Tampak Depan Toko',
                  style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: AppColors.textPrimary),
                ),
                const SizedBox(height: 8),
                InkWell(
                  onTap: _openImageSourceSheet,
                  borderRadius: BorderRadius.circular(10),
                  child: Container(
                    constraints: const BoxConstraints(minHeight: 148),
                    width: double.infinity,
                    padding: _selectedImage == null
                        ? const EdgeInsets.symmetric(horizontal: 18, vertical: 24)
                        : EdgeInsets.zero,
                    decoration: BoxDecoration(
                      color: AppColors.surface,
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: AppColors.border),
                    ),
                    child: _selectedImage != null
                        ? ClipRRect(
                            borderRadius: BorderRadius.circular(9),
                            child: Image.file(
                              _selectedImage!,
                              fit: BoxFit.cover,
                              width: double.infinity,
                              height: 180,
                            ),
                          )
                        : Column(
                            mainAxisSize: MainAxisSize.min,
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Icon(Icons.add_a_photo_outlined, size: 26, color: AppColors.primary),
                              SizedBox(height: 8),
                              Text(
                                'Unggah Foto Toko / Plang',
                                textAlign: TextAlign.center,
                                style: TextStyle(
                                  color: AppColors.textPrimary,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                              SizedBox(height: 4),
                              Text(
                                'Ketuk untuk memilih kamera atau galeri',
                                textAlign: TextAlign.center,
                                style: TextStyle(color: AppColors.textMuted, fontSize: 12.5),
                              ),
                            ],
                          ),
                  ),
                ),
                if (_selectedImage != null) ...[
                  const SizedBox(height: 8),
                  Align(
                    alignment: Alignment.centerRight,
                    child: OutlinedButton.icon(
                      icon: const Icon(Icons.photo_camera_outlined, size: 16),
                      label: const Text('Ganti Foto'),
                      onPressed: _openImageSourceSheet,
                    ),
                  ),
                ],
                const SizedBox(height: 22),

                Text(
                  '2. Identitas & Kontak Toko',
                  style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: AppColors.textPrimary),
                ),
                const SizedBox(height: 4),
                Text(
                  'Kode toko berawalan JOG-000xxxx dibuat otomatis berurutan saat disimpan.',
                  style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                ),
                const SizedBox(height: 10),
                TextFormField(
                  controller: _storeNameController,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(
                    labelText: 'Nama Toko *',
                    hintText: 'Contoh: Toko Berkah Malioboro',
                    prefixIcon: Icon(Icons.store),
                  ),
                  validator: (v) => (v == null || v.trim().isEmpty) ? 'Nama toko wajib diisi' : null,
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _ownerNameController,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(
                    labelText: 'Nama Pemilik / PIC *',
                    hintText: 'Nama pemilik atau penanggung jawab',
                    prefixIcon: Icon(Icons.person),
                  ),
                  validator: (v) => (v == null || v.trim().isEmpty) ? 'Nama pemilik wajib diisi' : null,
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _phoneController,
                  keyboardType: TextInputType.phone,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(
                    labelText: 'Nomor WhatsApp / Telepon *',
                    hintText: 'Nomor unik yang aktif',
                    prefixIcon: Icon(Icons.phone),
                  ),
                  validator: (v) => (v == null || v.trim().isEmpty) ? 'Nomor telepon wajib diisi' : null,
                ),
                const SizedBox(height: 22),

                Text(
                  '3. Alamat & Titik Lokasi Toko',
                  style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: AppColors.textPrimary),
                ),
                const SizedBox(height: 10),
                SizedBox(
                  width: double.infinity,
                  child: Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      OutlinedButton.icon(
                        style: OutlinedButton.styleFrom(
                          foregroundColor: AppColors.primary,
                          side: BorderSide(color: AppColors.primary),
                        ),
                        icon: const Icon(Icons.map_outlined, size: 18),
                        label: const Text('Pilih Titik & Alamat di Peta'),
                        onPressed: _openMapPicker,
                      ),
                      TextButton.icon(
                        icon: _isGettingLocation
                            ? const SizedBox(
                                width: 14,
                                height: 14,
                                child: CircularProgressIndicator(strokeWidth: 2),
                              )
                            : const Icon(Icons.my_location, size: 16),
                        label: Text(_isGettingLocation ? 'Mengambil GPS & Alamat...' : 'Gunakan GPS'),
                        onPressed: _isGettingLocation
                            ? null
                            : () => _fetchCurrentLocation(fillAddress: true),
                      ),
                    ],
                  ),
                ),
                if (_locationSourceTag != null) ...[
                  const SizedBox(height: 8),
                  Align(
                    alignment: Alignment.centerLeft,
                    child: StatusTag(
                      label: _locationSourceTag!,
                      icon: Icons.pin_drop_outlined,
                      foreground: AppColors.success,
                      background: AppColors.successSurface,
                    ),
                  ),
                ],
                const SizedBox(height: 12),
                TextFormField(
                  controller: _addressController,
                  minLines: 3,
                  maxLines: 5,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(
                    labelText: 'Alamat Lengkap *',
                    hintText: 'Pilih di peta atau tulis jalan, kecamatan, kota',
                    prefixIcon: Icon(Icons.location_city),
                  ),
                  validator: (v) => (v == null || v.trim().isEmpty) ? 'Alamat toko wajib diisi' : null,
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _addressDetailController,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(
                    labelText: 'Detail Alamat / Patokan (Opsional)',
                    hintText: 'Contoh: No. 14B, RT 03/RW 02, depan Masjid',
                    prefixIcon: Icon(Icons.home_work_outlined),
                  ),
                ),
                const SizedBox(height: 14),
                Row(
                  children: [
                    Expanded(
                      child: TextFormField(
                        controller: _latController,
                        style: const TextStyle(fontFeatures: AppTheme.tabularFigures),
                        keyboardType: const TextInputType.numberWithOptions(decimal: true, signed: true),
                        decoration: const InputDecoration(labelText: 'Latitude'),
                        validator: (v) => (v == null || v.isEmpty) ? 'Wajib diisi' : null,
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: TextFormField(
                        controller: _longController,
                        style: const TextStyle(fontFeatures: AppTheme.tabularFigures),
                        keyboardType: const TextInputType.numberWithOptions(decimal: true, signed: true),
                        decoration: const InputDecoration(labelText: 'Longitude'),
                        validator: (v) => (v == null || v.isEmpty) ? 'Wajib diisi' : null,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 16),
                DropdownButtonFormField<String>(
                  isExpanded: true,
                  initialValue: _scheduleOptions.contains(_selectedSchedule)
                      ? _selectedSchedule
                      : null,
                  decoration: const InputDecoration(
                    labelText: 'Jadwal Kunjungan Rutin',
                    helperText: 'Otomatis masuk jadwal hari ini agar bisa langsung check-in.',
                    prefixIcon: Icon(Icons.event_repeat_outlined),
                  ),
                  hint: const Text(
                    'Otomatis sesuai hari ini',
                    overflow: TextOverflow.ellipsis,
                  ),
                  items: _scheduleOptions.map((code) {
                    final isToday =
                        code == storeProvider.scheduleMeta?.scheduleCode;
                    return DropdownMenuItem<String>(
                      value: code,
                      child: Text(
                        isToday ? '$code (Hari Ini)' : code,
                        overflow: TextOverflow.ellipsis,
                      ),
                    );
                  }).toList(),
                  onChanged: (value) {
                    setState(() => _selectedSchedule = value);
                  },
                ),
                const SizedBox(height: 24),

                ElevatedButton(
                  onPressed: storeProvider.isLoading ? null : _handleSubmit,
                  child: storeProvider.isLoading
                      ? const SizedBox(
                          height: 20,
                          width: 20,
                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                        )
                      : const Text('Simpan & Daftarkan Toko'),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
