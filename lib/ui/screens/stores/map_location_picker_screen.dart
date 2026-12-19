import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/location_helper.dart';

/// Hasil pemilihan lokasi toko dari peta interaktif.
class MapPickedLocation {
  final double latitude;
  final double longitude;
  final String? address;

  const MapPickedLocation({
    required this.latitude,
    required this.longitude,
    this.address,
  });
}

/// Layar interaktif OpenStreetMap untuk menentukan koordinat titik dan alamat toko baru.
class MapLocationPickerScreen extends StatefulWidget {
  final double initialLatitude;
  final double initialLongitude;
  final Future<String?> Function(double lat, double lon)? reverseGeocode;
  final TileProvider? tileProvider;

  const MapLocationPickerScreen({
    super.key,
    required this.initialLatitude,
    required this.initialLongitude,
    this.reverseGeocode,
    this.tileProvider,
  });

  /// Menyusun string alamat lengkap dan mudah dibaca dari respons Nominatim OSM.
  static String? formatNominatimAddress(Map<String, dynamic> data) {
    final addr = data['address'];
    if (addr is Map) {
      final road = (addr['road'] ??
              addr['pedestrian'] ??
              addr['footway'] ??
              addr['living_street'] ??
              addr['path'] ??
              addr['residential'])
          ?.toString()
          .trim();
      final houseNo = addr['house_number']?.toString().trim();
      final street = (road != null && road.isNotEmpty)
          ? ((houseNo != null && houseNo.isNotEmpty) ? '$road No. $houseNo' : road)
          : null;

      final buildingName = (data['name'] ??
              addr['building'] ??
              addr['shop'] ??
              addr['amenity'] ??
              addr['office'] ??
              addr['commercial'])
          ?.toString()
          .trim();
      final localityDetail = (addr['hamlet'] ??
              addr['quarter'] ??
              addr['neighbourhood'] ??
              addr['allotments'])
          ?.toString()
          .trim();
      final village = (addr['village'] ?? addr['suburb'])?.toString().trim();
      final district = (addr['city_district'] ?? addr['subdistrict'] ?? addr['municipality'])
          ?.toString()
          .trim();
      final city = (addr['city'] ?? addr['town'])?.toString().trim();
      final county = addr['county']?.toString().trim();
      final state = addr['state']?.toString().trim();
      final postcode = addr['postcode']?.toString().trim();
      final stateWithPostal = (state != null && state.isNotEmpty)
          ? ((postcode != null && postcode.isNotEmpty) ? '$state $postcode' : state)
          : ((postcode != null && postcode.isNotEmpty) ? postcode : null);

      final rawParts = <String?>[
        if (buildingName != null &&
            buildingName.isNotEmpty &&
            buildingName != road &&
            buildingName != village)
          buildingName,
        street,
        localityDetail,
        village,
        district,
        city,
        if (county != null && county.isNotEmpty && county != city) county,
        stateWithPostal,
      ];

      final uniqueParts = <String>[];
      for (final p in rawParts) {
        if (p != null && p.isNotEmpty && !uniqueParts.contains(p)) {
          uniqueParts.add(p);
        }
      }
      if (uniqueParts.isNotEmpty) {
        return uniqueParts.join(', ');
      }
    }

    final displayName = data['display_name']?.toString().trim();
    return (displayName != null && displayName.isNotEmpty) ? displayName : null;
  }

  /// Reverse-geocode koordinat GPS/peta ke alamat lengkap Bahasa Indonesia via Nominatim OSM.
  static Future<String?> reverseGeocodeAddress(double lat, double lon) async {
    final dio = Dio(
      BaseOptions(
        connectTimeout: const Duration(seconds: 7),
        receiveTimeout: const Duration(seconds: 7),
        headers: const {
          'User-Agent': 'M21SalesApp/1.0 (field-distribution-picker)',
          'Accept': 'application/json',
        },
      ),
    );
    try {
      final response = await dio.get(
        'https://nominatim.openstreetmap.org/reverse',
        queryParameters: {
          'format': 'jsonv2',
          'lat': lat.toStringAsFixed(7),
          'lon': lon.toStringAsFixed(7),
          'zoom': '18',
          'accept-language': 'id',
          'addressdetails': '1',
          'namedetails': '1',
        },
      );
      if (response.statusCode == 200 && response.data is Map) {
        final data = Map<String, dynamic>.from(response.data as Map);
        final formatted = formatNominatimAddress(data);
        if (formatted != null && formatted.isNotEmpty) {
          return formatted;
        }
      }
    } catch (_) {
      // Tetap kembalikan null agar koordinat manual tetap dapat disimpan saat offline.
    } finally {
      dio.close();
    }
    return null;
  }

  @override
  State<MapLocationPickerScreen> createState() => _MapLocationPickerScreenState();
}

class _MapLocationPickerScreenState extends State<MapLocationPickerScreen> {
  final MapController _mapController = MapController();
  late LatLng _selectedPoint;
  double _currentZoom = 16.5;
  String? _resolvedAddress;
  bool _isResolvingAddress = false;
  bool _isLocatingGps = false;
  bool _tileLoadFailed = false;
  int _lookupGeneration = 0;

  @override
  void initState() {
    super.initState();
    _selectedPoint = LatLng(widget.initialLatitude, widget.initialLongitude);
    _lookupAddressFor(_selectedPoint);
  }

  @override
  void dispose() {
    _mapController.dispose();
    super.dispose();
  }

  Future<void> _lookupAddressFor(LatLng point) async {
    final requestId = ++_lookupGeneration;
    setState(() {
      _isResolvingAddress = true;
    });

    final resolver = widget.reverseGeocode ?? MapLocationPickerScreen.reverseGeocodeAddress;
    final resolved = await resolver(point.latitude, point.longitude);
    if (!mounted || requestId != _lookupGeneration) return;

    setState(() {
      _isResolvingAddress = false;
      _resolvedAddress = resolved;
    });
  }

  void _selectPoint(LatLng point, {bool recenter = false}) {
    setState(() {
      _selectedPoint = point;
    });
    if (recenter) {
      _mapController.move(point, _currentZoom);
    }
    _lookupAddressFor(point);
  }

  Future<void> _moveToCurrentGps() async {
    setState(() => _isLocatingGps = true);
    final pos = await LocationHelper.getCurrentPosition();
    if (!mounted) return;
    setState(() => _isLocatingGps = false);

    if (pos == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('GPS tidak aktif atau izin lokasi belum diberikan.'),
          backgroundColor: AppColors.danger,
        ),
      );
      return;
    }

    _selectPoint(LatLng(pos.latitude, pos.longitude), recenter: true);
  }

  void _adjustZoom(double delta) {
    final nextZoom = (_currentZoom + delta).clamp(4.0, 19.0);
    setState(() => _currentZoom = nextZoom);
    _mapController.move(_mapController.camera.center, nextZoom);
  }

  void _confirmSelection() {
    Navigator.of(context).pop(
      MapPickedLocation(
        latitude: _selectedPoint.latitude,
        longitude: _selectedPoint.longitude,
        address: _resolvedAddress,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Tentukan Titik Toko'),
        actions: [
          IconButton(
            tooltip: 'Gunakan lokasi GPS saat ini',
            onPressed: _isLocatingGps ? null : _moveToCurrentGps,
            icon: _isLocatingGps
                ? const SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                  )
                : const Icon(Icons.my_location),
          ),
        ],
      ),
      body: Column(
        children: [
          // Petunjuk singkat di bagian atas peta
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
            decoration: BoxDecoration(
              color: AppColors.surface,
              border: Border(bottom: BorderSide(color: AppColors.border)),
            ),
            child: Row(
              children: [
                Icon(Icons.touch_app_outlined, size: 18, color: AppColors.primary),
                SizedBox(width: 8),
                Expanded(
                  child: Text(
                    'Ketuk langsung lokasi toko pada peta untuk menempatkan pin.',
                    style: TextStyle(fontSize: 13, color: AppColors.textSecondary),
                  ),
                ),
              ],
            ),
          ),

          // Peta interaktif OpenStreetMap
          Expanded(
            child: Stack(
              children: [
                FlutterMap(
                  mapController: _mapController,
                  options: MapOptions(
                    initialCenter: _selectedPoint,
                    initialZoom: _currentZoom,
                    minZoom: 4,
                    maxZoom: 19,
                    backgroundColor: AppColors.surfaceVariant,
                    onTap: (_, point) => _selectPoint(point),
                    onPositionChanged: (camera, _) {
                      _currentZoom = camera.zoom;
                    },
                  ),
                  children: [
                    TileLayer(
                      urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                      userAgentPackageName: 'com.example.m21_sales_app',
                      tileProvider: widget.tileProvider,
                      errorTileCallback: (_, _, _) {
                        if (!_tileLoadFailed && mounted) {
                          WidgetsBinding.instance.addPostFrameCallback((_) {
                            if (mounted && !_tileLoadFailed) {
                              setState(() => _tileLoadFailed = true);
                            }
                          });
                        }
                      },
                    ),
                    MarkerLayer(
                      markers: [
                        Marker(
                          point: _selectedPoint,
                          width: 44,
                          height: 44,
                          alignment: Alignment.topCenter,
                          child: Icon(
                            Icons.location_pin,
                            size: 44,
                            color: AppColors.danger,
                          ),
                        ),
                      ],
                    ),
                    const RichAttributionWidget(
                      attributions: [
                        TextSourceAttribution('OpenStreetMap contributors'),
                      ],
                    ),
                  ],
                ),

                if (_tileLoadFailed)
                  Positioned(
                    top: 12,
                    left: 12,
                    right: 68,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                      decoration: BoxDecoration(
                        color: AppColors.surface,
                        borderRadius: BorderRadius.circular(8),
                        border: Border.all(color: AppColors.border),
                      ),
                      child: Row(
                        children: [
                          Icon(Icons.wifi_off, size: 16, color: AppColors.accent),
                          SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Peta membutuhkan koneksi internet; koordinat tetap dapat disimpan.',
                              style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),

                // Kontrol zoom +/- yang mudah disentuh (48x48), berjarak aman di atas tombol atribusi
                Positioned(
                  right: 12,
                  bottom: 72,
                  child: Card(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        IconButton(
                          tooltip: 'Perbesar peta',
                          icon: const Icon(Icons.add),
                          onPressed: () => _adjustZoom(1),
                        ),
                        const SizedBox(width: 40, child: Divider()),
                        IconButton(
                          tooltip: 'Perkecil peta',
                          icon: const Icon(Icons.remove),
                          onPressed: () => _adjustZoom(-1),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),

          // Ringkasan koordinat & alamat hasil pin peta
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: AppColors.surface,
              border: Border(top: BorderSide(color: AppColors.border)),
            ),
            child: SafeArea(
              top: false,
              child: ConstrainedBox(
                constraints: BoxConstraints(
                  maxHeight: MediaQuery.sizeOf(context).height * 0.42,
                ),
                child: SingleChildScrollView(
                  child: Center(
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 780),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Padding(
                                padding: EdgeInsets.only(top: 2),
                                child: Icon(Icons.pin_drop_outlined, size: 20, color: AppColors.primary),
                              ),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      '${_selectedPoint.latitude.toStringAsFixed(6)}, ${_selectedPoint.longitude.toStringAsFixed(6)}',
                                      style: TextStyle(
                                        fontWeight: FontWeight.w700,
                                        fontSize: 14,
                                        color: AppColors.textPrimary,
                                        fontFeatures: AppTheme.tabularFigures,
                                      ),
                                    ),
                                    const SizedBox(height: 4),
                                    if (_isResolvingAddress)
                                      Row(
                                        children: [
                                          SizedBox(
                                            width: 13,
                                            height: 13,
                                            child: CircularProgressIndicator(strokeWidth: 2),
                                          ),
                                          SizedBox(width: 8),
                                          Expanded(
                                            child: Text(
                                              'Mencari alamat dari titik peta...',
                                              style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                                            ),
                                          ),
                                        ],
                                      )
                                    else
                                      Text(
                                        _resolvedAddress ??
                                            'Alamat otomatis tidak tersedia saat ini. Koordinat tetap dapat dipakai dan alamat diisi manual.',
                                        style: TextStyle(
                                          fontSize: 12,
                                          color: AppColors.textSecondary,
                                          height: 1.35,
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 14),
                          ElevatedButton.icon(
                            icon: const Icon(Icons.check_circle_outline, size: 18),
                            label: const Text('Gunakan Titik & Alamat Ini'),
                            onPressed: _confirmSelection,
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
