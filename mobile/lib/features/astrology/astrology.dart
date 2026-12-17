import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../core/network/api_client.dart';
import '../../l10n/app_strings.dart';
import '../auth/auth.dart';

class AstrologyRepository {
  AstrologyRepository(this._api);
  final ApiClient _api;

  Future<Map<String, dynamic>> panchang({DateTime? date}) =>
      _api.get('/panchang', query: {
        if (date != null) 'date': DateFormat('yyyy-MM-dd').format(date),
      });

  Future<List<Map<String, dynamic>>> birthProfiles() async {
    final data = await _api.get('/birth-profiles');
    final list = data['birth_profiles'] ?? data['items'] ?? data['value'];
    if (list is List) {
      return list.map((e) => e as Map<String, dynamic>).toList();
    }
    return [];
  }

  Future<Map<String, dynamic>> createBirthProfile(Map<String, dynamic> body) =>
      _api.post('/birth-profiles', body: body);

  Future<Map<String, dynamic>> generateKundli(int profileId) =>
      _api.post('/kundli', body: {'profile_id': profileId});
}

final astrologyRepositoryProvider = Provider<AstrologyRepository>(
    (ref) => AstrologyRepository(ref.watch(apiClientProvider)));

/// Renders the calculated panchang payload generically (keys come from
/// the server engine; values are never computed on-device).
class PanchangScreen extends ConsumerStatefulWidget {
  const PanchangScreen({super.key});
  @override
  ConsumerState<PanchangScreen> createState() => _PanchangScreenState();
}

class _PanchangScreenState extends ConsumerState<PanchangScreen> {
  DateTime _date = DateTime.now();
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() =>
      ref.read(astrologyRepositoryProvider).panchang(date: _date);

  @override
  Widget build(BuildContext context) {
    final s = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(s.t('panchang'))),
      body: Column(children: [
        ListTile(
          title: Text(DateFormat('yyyy-MM-dd').format(_date)),
          trailing: const Icon(Icons.calendar_month),
          onTap: () async {
            final picked = await showDatePicker(
              context: context,
              initialDate: _date,
              firstDate: DateTime(2000),
              lastDate: DateTime(2100),
            );
            if (picked != null) {
              setState(() { _date = picked; _future = _load(); });
            }
          },
        ),
        Expanded(
          child: FutureBuilder<Map<String, dynamic>>(
            future: _future,
            builder: (context, snapshot) {
              if (snapshot.connectionState == ConnectionState.waiting) {
                return const Center(child: CircularProgressIndicator());
              }
              if (snapshot.hasError) {
                return Center(child: Text(snapshot.error.toString()));
              }
              return ListView(
                children: _rows(snapshot.data ?? {}),
              );
            },
          ),
        ),
      ]),
    );
  }

  List<Widget> _rows(Map<String, dynamic> data) {
    final rows = <Widget>[];
    data.forEach((key, value) {
      if (value is Map<String, dynamic>) {
        rows.add(ListTile(
            title: Text(key, style: const TextStyle(fontWeight: FontWeight.bold))));
        rows.addAll(_rows(value));
      } else if (value is List) {
        rows.add(ListTile(title: Text(key), subtitle: Text(value.join(', '))));
      } else if (value != null) {
        rows.add(ListTile(title: Text(key), trailing: Text(value.toString())));
      }
    });
    return rows;
  }
}

class KundliScreen extends ConsumerStatefulWidget {
  const KundliScreen({super.key});
  @override
  ConsumerState<KundliScreen> createState() => _KundliScreenState();
}

class _KundliScreenState extends ConsumerState<KundliScreen> {
  final _name = TextEditingController();
  final _place = TextEditingController(text: 'Kathmandu');
  DateTime? _birthDate;
  String? _result;
  String? _error;
  bool _busy = false;

  Future<void> _generate() async {
    if (_birthDate == null || _name.text.trim().isEmpty) {
      setState(() => _error = 'Name and birth date are required.');
      return;
    }
    setState(() { _busy = true; _error = null; });
    try {
      final repo = ref.read(astrologyRepositoryProvider);
      // Default Kathmandu coordinates; a place picker with geocoding
      // replaces these before release (docs/mobile/screen-spec.md).
      final profile = await repo.createBirthProfile({
        'name': _name.text.trim(),
        'birth_date': DateFormat('yyyy-MM-dd').format(_birthDate!),
        'time_unknown': true,
        'birth_place': _place.text.trim(),
        'latitude': 27.7172,
        'longitude': 85.3240,
        'timezone': 'Asia/Kathmandu',
        'is_primary': true,
      });
      final kundli = await repo.generateKundli((profile['id'] as num).toInt());
      setState(() => _result =
          'Kundli ${kundli['uuid']} generated (${kundli['ayanamsa'] ?? 'lahiri'}). '
          'Chart rendering is specified in docs/mobile/screen-spec.md.');
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppStrings.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(s.t('kundli'))),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(children: [
          TextField(controller: _name,
              decoration: InputDecoration(labelText: s.t('name'))),
          TextField(controller: _place,
              decoration: const InputDecoration(labelText: 'Birth place')),
          ListTile(
            title: Text(_birthDate == null
                ? 'Birth date'
                : DateFormat('yyyy-MM-dd').format(_birthDate!)),
            trailing: const Icon(Icons.calendar_month),
            onTap: () async {
              final picked = await showDatePicker(
                context: context,
                initialDate: DateTime(2000),
                firstDate: DateTime(1900),
                lastDate: DateTime.now(),
              );
              if (picked != null) setState(() => _birthDate = picked);
            },
          ),
          if (_error != null)
            Text(_error!, style: const TextStyle(color: Colors.red)),
          if (_result != null) Text(_result!),
          const SizedBox(height: 16),
          FilledButton(
              onPressed: _busy ? null : _generate, child: Text(s.t('kundli'))),
        ]),
      ),
    );
  }
}
