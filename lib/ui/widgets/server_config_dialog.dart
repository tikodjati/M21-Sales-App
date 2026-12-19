import 'package:flutter/material.dart';
import '../../core/constants/api_endpoints.dart';
import '../../core/constants/app_colors.dart';

/// Dialog pengaturan & pemindaian alamat IP server backend untuk kebutuhan demo nirkabel (Wi-Fi/Hotspot) maupun USB.
class ServerConfigDialog extends StatefulWidget {
  const ServerConfigDialog({super.key});

  static Future<void> show(BuildContext context) {
    return showDialog(
      context: context,
      builder: (_) => const ServerConfigDialog(),
    );
  }

  @override
  State<ServerConfigDialog> createState() => _ServerConfigDialogState();
}

class _ServerConfigDialogState extends State<ServerConfigDialog> {
  late final TextEditingController _hostController;
  bool _isBusy = false;
  String? _statusMessage;
  bool _isSuccess = false;

  @override
  void initState() {
    super.initState();
    _hostController = TextEditingController(text: ApiEndpoints.host);
  }

  @override
  void dispose() {
    _hostController.dispose();
    super.dispose();
  }

  Future<void> _testAndSave() async {
    setState(() {
      _isBusy = true;
      _statusMessage = 'Menguji koneksi ke ${_hostController.text.trim()}...';
      _isSuccess = false;
    });

    final ok = await ApiEndpoints.setCustomHost(_hostController.text);
    if (!mounted) return;

    setState(() {
      _isBusy = false;
      _isSuccess = ok;
      if (ok) {
        _hostController.text = ApiEndpoints.host;
        _statusMessage = 'Terhubung ke ${ApiEndpoints.origin}!';
      } else {
        _statusMessage = 'Server tidak merespons. Cek alamat URL/IP server, koneksi internet/Wi-Fi, dan pastikan backend aktif.';
      }
    });
  }

  Future<void> _autoScanWifi() async {
    setState(() {
      _isBusy = true;
      _statusMessage = 'Memindai jaringan Wi-Fi / Hotspot / USB...';
      _isSuccess = false;
    });

    await ApiEndpoints.clearCustomHost();
    final detected = await ApiEndpoints.autoDetectHost(preferWifi: true);
    if (!mounted) return;

    setState(() {
      _isBusy = false;
      _hostController.text = ApiEndpoints.host;
      if (detected != null) {
        _isSuccess = true;
        _statusMessage = 'Ditemukan server aktif: ${ApiEndpoints.connectionModeLabel}';
      } else {
        _isSuccess = false;
        _statusMessage = 'Tidak ditemukan server aktif pada jaringan saat ini.';
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Row(
        children: [
          Icon(Icons.wifi_tethering, color: AppColors.primary),
          SizedBox(width: 8),
          Expanded(
            child: Text('Koneksi Server', style: TextStyle(fontSize: 18)),
          ),
        ],
      ),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ValueListenableBuilder<String>(
              valueListenable: ApiEndpoints.hostNotifier,
              builder: (context, host, _) {
                return Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: AppColors.surfaceVariant,
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Text(
                    'Aktif saat ini:\n${ApiEndpoints.connectionModeLabel}',
                    style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                  ),
                );
              },
            ),
            const SizedBox(height: 14),
            TextField(
              controller: _hostController,
              enabled: !_isBusy,
              decoration: const InputDecoration(
                labelText: 'Alamat Server / URL Backend',
                hintText: 'Contoh: https://m21-sales-trial.onrender.com atau 192.168.1.9',
                prefixIcon: Icon(Icons.dns_outlined),
              ),
              keyboardType: TextInputType.url,
            ),
            const SizedBox(height: 10),
            OutlinedButton.icon(
              icon: const Icon(Icons.radar, size: 18),
              label: const Text('Scan Otomatis Wi-Fi / USB'),
              onPressed: _isBusy ? null : _autoScanWifi,
            ),
            if (_statusMessage != null) ...[
              const SizedBox(height: 12),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (!_isBusy)
                    Padding(
                      padding: const EdgeInsets.only(top: 1, right: 6),
                      child: Icon(
                        _isSuccess ? Icons.check_circle_outline : Icons.error_outline,
                        size: 16,
                        color: _isSuccess ? AppColors.success : AppColors.danger,
                      ),
                    ),
                  Expanded(
                    child: Text(
                      _statusMessage!,
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: _isBusy
                            ? AppColors.textSecondary
                            : (_isSuccess ? AppColors.success : AppColors.danger),
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: _isBusy ? null : () => Navigator.of(context).pop(),
          child: const Text('Tutup'),
        ),
        ElevatedButton(
          onPressed: _isBusy ? null : _testAndSave,
          child: _isBusy
              ? const SizedBox(
                  width: 16,
                  height: 16,
                  child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                )
              : const Text('Simpan & Test'),
        ),
      ],
    );
  }
}
