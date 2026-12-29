import 'dart:async';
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

/// Hasil pencarian lokasi pada peta (via Nominatim OpenStreetMap atau koordinat langsung).
class MapSearchResult {
  final String title;
  final String subtitle;
  final double latitude;
  final double longitude;

  const MapSearchResult({
    required this.title,
    required this.subtitle,
    required this.latitude,
    required this.longitude,
  });
}

/// Layar interaktif OpenStreetMap untuk menentukan koordinat titik dan alamat toko baru.
class MapLocationPickerScreen extends StatefulWidget {
  final double initialLatitude;
  final double initialLongitude;
  final Future<String?> Function(double lat, double lon)? reverseGeocode;
  final Future<List<MapSearchResult>> Function(String query)? placeSearch;
  final TileProvider? tileProvider;

  const MapLocationPickerScreen({
    super.key,
    required this.initialLatitude,
    required this.initialLongitude,
    this.reverseGeocode,
    this.placeSearch,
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

  /// Mencari lokasi/jalan/tempat di peta via Nominatim OSM (serta mendukung tempel koordinat "lat, lng").
  static Future<List<MapSearchResult>> searchLocations(String rawQuery) async {
    final query = rawQuery.trim();
    if (query.length < 2) return const [];

    // Dukungan cepat bila sales menempel koordinat langsung (mis. "-7.7892, 110.3910")
    final coordMatch = RegExp(r'^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$').firstMatch(query);
    if (coordMatch != null) {
      final lat = double.tryParse(coordMatch.group(1)!);
      final lng = double.tryParse(coordMatch.group(2)!);
      if (lat != null && lng != null && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
        return [
          MapSearchResult(
            title: 'Titik Koordinat ${lat.toStringAsFixed(6)}, ${lng.toStringAsFixed(6)}',
            subtitle: 'Ketuk untuk memindahkan pin ke koordinat ini',
            latitude: lat,
            longitude: lng,
          ),
        ];
      }
    }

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
        'https://nominatim.openstreetmap.org/search',
        queryParameters: {
          'q': query,
          'format': 'jsonv2',
          'addressdetails': '1',
          'limit': '6',
          'countrycodes': 'id',
          'accept-language': 'id',
          'viewbox': '109.8,-7.2,111.2,-8.5',
        },
      );
      if (response.statusCode == 200 && response.data is List) {
        final results = <MapSearchResult>[];
        for (final entry in response.data as List) {
          if (entry is! Map) continue;
          final map = Map<String, dynamic>.from(entry);
          final lat = double.tryParse(map['lat']?.toString() ?? '');
          final lng = double.tryParse(map['lon']?.toString() ?? '');
          if (lat == null || lng == null) continue;

          final formatted = formatNominatimAddress(map) ??
              map['display_name']?.toString().trim() ??
              '${lat.toStringAsFixed(6)}, ${lng.toStringAsFixed(6)}';
          final explicitName = map['name']?.toString().trim();
          final title = (explicitName != null && explicitName.isNotEmpty)
              ? explicitName
              : formatted.split(',').first.trim();

          results.add(
            MapSearchResult(
              title: title,
              subtitle: formatted,
              latitude: lat,
              longitude: lng,
            ),
          );
        }
        return results;
      }
    } catch (_) {
      return const [];
    } finally {
      dio.close();
    }
    return const [];
  }

  @override
  State<MapLocationPickerScreen> createState() => _MapLocationPickerScreenState();
}

class _MapLocationPickerScreenState extends State<MapLocationPickerScreen> {
  final MapController _mapController = MapController();
  final TextEditingController _searchController = TextEditingController();
  final FocusNode _searchFocusNode = FocusNode();
  Timer? _searchDebounce;

  late LatLng _selectedPoint;
  double _currentZoom = 16.5;
  String? _resolvedAddress;
  bool _isResolvingAddress = false;
  bool _isLocatingGps = false;
  bool _tileLoadFailed = false;
  int _lookupGeneration = 0;

  bool _isSearchingPlaces = false;
  bool _showSearchResults = false;
  String? _searchEmptyMessage;
  List<MapSearchResult> _searchResults = const [];
  int _searchGeneration = 0;

  @override
  void initState() {
    super.initState();
    _selectedPoint = LatLng(widget.initialLatitude, widget.initialLongitude);
    _lookupAddressFor(_selectedPoint);
  }

  @override
  void dispose() {
    _searchDebounce?.cancel();
    _searchController.dispose();
    _searchFocusNode.dispose();
    _mapController.dispose();
    super.dispose();
  }

  void _onSearchQueryChanged(String value) {
    _searchDebounce?.cancel();
    final trimmed = value.trim();
    if (trimmed.isEmpty) {
      setState(() {
        _isSearchingPlaces = false;
        _showSearchResults = false;
        _searchResults = const [];
        _searchEmptyMessage = null;
      });
      return;
    }

    // Perbarui icon clear / state langsung
    setState(() {});

    if (trimmed.length < 3 && !trimmed.contains(',')) {
      return;
    }

    _searchDebounce = Timer(const Duration(milliseconds: 450), () {
      if (mounted) _executePlaceSearch(trimmed);
    });
  }

  Future<void> _executePlaceSearch(String rawQuery) async {
    final query = rawQuery.trim();
    if (query.length < 2) return;

    final requestId = ++_searchGeneration;
    setState(() {
      _isSearchingPlaces = true;
      _showSearchResults = true;
      _searchEmptyMessage = null;
    });

    final searcher = widget.placeSearch ?? MapLocationPickerScreen.searchLocations;
    final results = await searcher(query);
    if (!mounted || requestId != _searchGeneration) return;

    setState(() {
      _isSearchingPlaces = false;
      _searchResults = results;
      _searchEmptyMessage = results.isEmpty
          ? 'Lokasi tidak ditemukan. Coba tambah nama jalan/kecamatan atau ketuk langsung di peta.'
          : null;
    });
  }

  void _clearSearch() {
    _searchDebounce?.cancel();
    _searchGeneration++;
    _searchController.clear();
    setState(() {
      _isSearchingPlaces = false;
      _showSearchResults = false;
      _searchResults = const [];
      _searchEmptyMessage = null;
    });
  }

  void _selectSearchResult(MapSearchResult item) {
    _searchDebounce?.cancel();
    _searchFocusNode.unfocus();
    final target = LatLng(item.latitude, item.longitude);
    const nextZoom = 17.0;
    setState(() {
      _showSearchResults = false;
      _currentZoom = nextZoom;
      _selectedPoint = target;
      _resolvedAddress = item.subtitle.startsWith('Ketuk untuk memindahkan') ? null : item.subtitle;
    });
    _mapController.move(target, nextZoom);
    _lookupAddressFor(target);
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
          // Kolom pencarian lokasi pada peta
          Container(
            width: double.infinity,
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
            decoration: BoxDecoration(
              color: AppColors.surface,
              border: Border(bottom: BorderSide(color: AppColors.border)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: _searchController,
                  focusNode: _searchFocusNode,
                  textInputAction: TextInputAction.search,
                  onChanged: _onSearchQueryChanged,
                  onSubmitted: _executePlaceSearch,
                  decoration: InputDecoration(
                    hintText: 'Cari nama jalan, pasar, toko, atau tempel lat, lng...',
                    filled: true,
                    fillColor: AppColors.inputFill,
                    prefixIcon: Icon(Icons.search_rounded, size: 20, color: AppColors.textMuted),
                    suffixIcon: _isSearchingPlaces
                        ? const Padding(
                            padding: EdgeInsets.all(14),
                            child: SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            ),
                          )
                        : _searchController.text.isNotEmpty
                            ? IconButton(
                                tooltip: 'Hapus pencarian',
                                icon: const Icon(Icons.close_rounded, size: 18),
                                onPressed: _clearSearch,
                              )
                            : IconButton(
                                tooltip: 'Cari lokasi',
                                icon: Icon(Icons.arrow_forward_rounded, size: 18, color: AppColors.primary),
                                onPressed: () => _executePlaceSearch(_searchController.text),
                              ),
                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                    enabledBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(8),
                      borderSide: BorderSide(color: AppColors.border),
                    ),
                    focusedBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(8),
                      borderSide: BorderSide(color: AppColors.primary, width: 1.5),
                    ),
                  ),
                ),
                const SizedBox(height: 6),
                Row(
                  children: [
                    Icon(Icons.touch_app_outlined, size: 14, color: AppColors.textMuted),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        'Cari lokasi di atas atau ketuk langsung titik toko pada peta.',
                        style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                      ),
                    ),
                  ],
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
                    onTap: (_, point) {
                      if (_showSearchResults) {
                        _searchFocusNode.unfocus();
                        setState(() => _showSearchResults = false);
                      }
                      _selectPoint(point);
                    },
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

                if (_showSearchResults)
                  Positioned(
                    top: 8,
                    left: 12,
                    right: 12,
                    child: Material(
                      color: AppColors.surface,
                      elevation: 3,
                      borderRadius: BorderRadius.circular(10),
                      clipBehavior: Clip.antiAlias,
                      child: Container(
                        constraints: BoxConstraints(
                          maxHeight: (MediaQuery.sizeOf(context).height * 0.32).clamp(160.0, 280.0),
                        ),
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: AppColors.border),
                        ),
                        child: _isSearchingPlaces && _searchResults.isEmpty
                            ? Padding(
                                padding: const EdgeInsets.all(16),
                                child: Row(
                                  children: [
                                    const SizedBox(
                                      width: 16,
                                      height: 16,
                                      child: CircularProgressIndicator(strokeWidth: 2),
                                    ),
                                    const SizedBox(width: 10),
                                    Expanded(
                                      child: Text(
                                        'Mencari lokasi...',
                                        style: TextStyle(fontSize: 13, color: AppColors.textSecondary),
                                      ),
                                    ),
                                  ],
                                ),
                              )
                            : _searchEmptyMessage != null
                                ? Padding(
                                    padding: const EdgeInsets.all(14),
                                    child: Text(
                                      _searchEmptyMessage!,
                                      style: TextStyle(fontSize: 12.5, color: AppColors.textSecondary),
                                    ),
                                  )
                                : ListView.separated(
                                    shrinkWrap: true,
                                    padding: EdgeInsets.zero,
                                    itemCount: _searchResults.length,
                                    separatorBuilder: (_, _) => Divider(height: 1, color: AppColors.border),
                                    itemBuilder: (context, index) {
                                      final item = _searchResults[index];
                                      return ListTile(
                                        dense: true,
                                        leading: Icon(
                                          Icons.place_outlined,
                                          size: 20,
                                          color: AppColors.primary,
                                        ),
                                        title: Text(
                                          item.title,
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                          style: TextStyle(
                                            fontSize: 13.5,
                                            fontWeight: FontWeight.w600,
                                            color: AppColors.textPrimary,
                                          ),
                                        ),
                                        subtitle: Text(
                                          item.subtitle,
                                          maxLines: 2,
                                          overflow: TextOverflow.ellipsis,
                                          style: TextStyle(
                                            fontSize: 11.5,
                                            color: AppColors.textMuted,
                                          ),
                                        ),
                                        onTap: () => _selectSearchResult(item),
                                      );
                                    },
                                  ),
                      ),
                    ),
                  ),

                if (_tileLoadFailed && !_showSearchResults)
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
