import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:remoco_app/services/api_constants.dart';
import 'package:remoco_app/services/api_http.dart' as http;

/// At-risk work, derived rather than stored.
///
/// Four buckets: already overdue, falling due inside an adjustable horizon,
/// high-priority work nobody has started, and tasks with no member attached.
class AlertsPage extends StatefulWidget {
  const AlertsPage({super.key});

  @override
  State<AlertsPage> createState() => _AlertsPageState();
}

class _AlertsPageState extends State<AlertsPage> {
  static const _accent = Color(0xFF2563EB);

  bool _loading = true;
  String? _error;
  Map<String, dynamic> _alerts = {};
  Map<String, dynamic> _counts = {};
  int _horizon = 7;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await http
          .get(Uri.parse(
              'http://$apiHost/remoco_app/api/get_alerts.php?days=$_horizon'))
          .timeout(const Duration(seconds: 20));
      final data = json.decode(res.body);
      if (!mounted) return;
      if (data['status'] == 'success') {
        setState(() {
          _alerts = Map<String, dynamic>.from(data['alerts'] ?? {});
          _counts = Map<String, dynamic>.from(data['counts'] ?? {});
          _loading = false;
        });
      } else {
        setState(() {
          _error = data['message']?.toString() ?? 'Could not load alerts.';
          _loading = false;
        });
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = 'Could not reach the server.';
        _loading = false;
      });
    }
  }

  String _formatDate(String? iso) {
    if (iso == null || iso.isEmpty) return 'No due date';
    try {
      return DateFormat('d MMM yyyy').format(DateTime.parse(iso));
    } catch (_) {
      return iso;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF0F4F8),
      appBar: AppBar(
        automaticallyImplyLeading: false,
        centerTitle: true,
        backgroundColor: _accent,
        title: const Text('Alerts',
            style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
        actions: [
          IconButton(
              icon: const Icon(Icons.refresh, color: Colors.white),
              onPressed: _load,
              tooltip: 'Refresh'),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? _errorState()
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.fromLTRB(14, 14, 14, 24),
                    children: [
                      _horizonSelector(),
                      const SizedBox(height: 14),
                      _section(
                        'Overdue',
                        _counts['overdue'] ?? 0,
                        const Color(0xFFDC2626),
                        Icons.warning_amber_rounded,
                        _alerts['overdue'],
                      ),
                      _section(
                        'Due within $_horizon days',
                        _counts['due_soon'] ?? 0,
                        const Color(0xFFD97706),
                        Icons.schedule,
                        _alerts['due_soon'],
                      ),
                      _section(
                        'High priority, not started',
                        _counts['unstarted_high'] ?? 0,
                        const Color(0xFF7C3AED),
                        Icons.priority_high,
                        _alerts['unstarted_high'],
                      ),
                      _section(
                        'No member assigned',
                        _counts['unassigned'] ?? 0,
                        const Color(0xFF0EA5E9),
                        Icons.person_off_outlined,
                        _alerts['unassigned'],
                      ),
                    ],
                  ),
                ),
    );
  }

  Widget _horizonSelector() => Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: const Color(0xFFE2E8F0)),
        ),
        child: Row(
          children: [
            const Icon(Icons.tune, size: 18, color: Color(0xFF64748B)),
            const SizedBox(width: 10),
            const Text('Horizon',
                style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: Color(0xFF334155))),
            const Spacer(),
            ...[3, 7, 14, 30].map((d) => Padding(
                  padding: const EdgeInsets.only(left: 6),
                  child: ChoiceChip(
                    label: Text('${d}d'),
                    selected: _horizon == d,
                    onSelected: (_) {
                      setState(() => _horizon = d);
                      _load();
                    },
                    selectedColor: _accent,
                    backgroundColor: const Color(0xFFF1F5F9),
                    labelStyle: TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w600,
                      color: _horizon == d ? Colors.white : const Color(0xFF334155),
                    ),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(20),
                      side: const BorderSide(color: Color(0xFFE2E8F0)),
                    ),
                  ),
                )),
          ],
        ),
      );

  Widget _section(
      String title, int count, Color colour, IconData icon, dynamic rows) {
    final list = List<Map<String, dynamic>>.from(rows ?? const []);
    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: colour.withAlpha(16),
              borderRadius:
                  const BorderRadius.vertical(top: Radius.circular(13)),
            ),
            child: Row(
              children: [
                Icon(icon, size: 19, color: colour),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(title,
                      style: const TextStyle(
                          fontSize: 13.5,
                          fontWeight: FontWeight.w700,
                          color: Color(0xFF0F172A))),
                ),
                Container(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                  decoration: BoxDecoration(
                    color: colour,
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text('$count',
                      style: const TextStyle(
                          fontSize: 11.5,
                          fontWeight: FontWeight.w800,
                          color: Colors.white)),
                ),
              ],
            ),
          ),
          if (list.isEmpty)
            const Padding(
              padding: EdgeInsets.all(16),
              child: Row(
                children: [
                  Icon(Icons.check_circle_outline,
                      size: 16, color: Color(0xFF16A34A)),
                  SizedBox(width: 8),
                  Text('Nothing here — all clear',
                      style:
                          TextStyle(fontSize: 12.5, color: Color(0xFF64748B))),
                ],
              ),
            )
          else
            ...list.map((t) => Padding(
                  padding: const EdgeInsets.fromLTRB(14, 10, 14, 10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(t['title'].toString(),
                          style: const TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                              color: Color(0xFF0F172A))),
                      const SizedBox(height: 4),
                      Wrap(
                        spacing: 12,
                        children: [
                          Text(_formatDate(t['due_date']?.toString()),
                              style: TextStyle(fontSize: 11.5, color: colour)),
                          Text(t['task_priority'].toString(),
                              style: const TextStyle(
                                  fontSize: 11.5, color: Color(0xFF64748B))),
                          Text(t['task_status'].toString(),
                              style: const TextStyle(
                                  fontSize: 11.5, color: Color(0xFF64748B))),
                          if ((t['team_lead_name'] ?? '').toString().isNotEmpty)
                            Text(t['team_lead_name'].toString(),
                                style: const TextStyle(
                                    fontSize: 11.5, color: Color(0xFF94A3B8))),
                        ],
                      ),
                    ],
                  ),
                )),
        ],
      ),
    );
  }

  Widget _errorState() => Center(
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            const Icon(Icons.cloud_off_outlined,
                size: 52, color: Color(0xFF94A3B8)),
            const SizedBox(height: 12),
            Text(_error!,
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 14, color: Color(0xFF475569))),
            const SizedBox(height: 14),
            FilledButton.icon(
                onPressed: _load,
                icon: const Icon(Icons.refresh),
                label: const Text('Try again')),
          ],
        ),
      );
}
