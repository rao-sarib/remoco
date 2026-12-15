import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:remoco_app/services/api_constants.dart';
import 'package:remoco_app/services/api_http.dart' as http;

/// Reporting and analytics for every role.
///
/// Like the task list, the scope is derived server-side from the bearer token,
/// so a company sees the whole organisation while an employee sees only the work
/// their role covers.
class ReportsPage extends StatefulWidget {
  const ReportsPage({super.key});

  @override
  State<ReportsPage> createState() => _ReportsPageState();
}

class _ReportsPageState extends State<ReportsPage> {
  static const _accent = Color(0xFF2563EB);

  bool _loading = true;
  String? _error;
  Map<String, dynamic> _summary = {};
  Map<String, dynamic> _priority = {};
  Map<String, dynamic> _checkpoints = {};
  List<Map<String, dynamic>> _byLead = [];
  Map<String, dynamic>? _workforce;
  String _scope = '';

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
          .get(Uri.parse('http://$apiHost/remoco_app/api/get_reports.php'))
          .timeout(const Duration(seconds: 20));
      final data = json.decode(res.body);
      if (!mounted) return;
      if (data['status'] == 'success') {
        setState(() {
          _summary = Map<String, dynamic>.from(data['summary'] ?? {});
          _priority = Map<String, dynamic>.from(data['priority'] ?? {});
          _checkpoints = Map<String, dynamic>.from(data['checkpoints'] ?? {});
          _byLead = List<Map<String, dynamic>>.from(data['by_team_lead'] ?? []);
          _workforce = data['workforce'] == null
              ? null
              : Map<String, dynamic>.from(data['workforce']);
          _scope = (data['scope'] ?? '').toString();
          _loading = false;
        });
      } else {
        setState(() {
          _error = data['message']?.toString() ?? 'Could not build the report.';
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF0F4F8),
      appBar: AppBar(
        automaticallyImplyLeading: false,
        centerTitle: true,
        backgroundColor: _accent,
        title: const Text('Reports & Analytics',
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
                      if (_scope.isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 10),
                          child: Text(
                            _scope == 'company'
                                ? 'Company-wide'
                                : 'Scoped to your role: $_scope',
                            style: const TextStyle(
                                fontSize: 12, color: Color(0xFF64748B)),
                          ),
                        ),
                      _completionCard(),
                      const SizedBox(height: 14),
                      _statusBreakdown(),
                      const SizedBox(height: 14),
                      _priorityBreakdown(),
                      const SizedBox(height: 14),
                      _checkpointCard(),
                      if (_byLead.isNotEmpty) ...[
                        const SizedBox(height: 14),
                        _leadTable(),
                      ],
                      if (_workforce != null) ...[
                        const SizedBox(height: 14),
                        _workforceCard(),
                      ],
                    ],
                  ),
                ),
    );
  }

  int _n(Map<String, dynamic> m, String k) => (m[k] ?? 0) as int;

  Widget _card({required String title, required Widget child}) => Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: const Color(0xFFE2E8F0)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title,
                style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w700,
                    color: Color(0xFF0F172A))),
            const SizedBox(height: 14),
            child,
          ],
        ),
      );

  Widget _completionCard() {
    final rate = _n(_summary, 'completion_rate');
    return _card(
      title: 'Delivery',
      child: Column(
        children: [
          Row(
            children: [
              SizedBox(
                height: 86,
                width: 86,
                child: Stack(
                  alignment: Alignment.center,
                  children: [
                    SizedBox(
                      height: 86,
                      width: 86,
                      child: CircularProgressIndicator(
                        value: rate / 100,
                        strokeWidth: 9,
                        backgroundColor: const Color(0xFFE2E8F0),
                        valueColor:
                            const AlwaysStoppedAnimation(Color(0xFF16A34A)),
                      ),
                    ),
                    Text('$rate%',
                        style: const TextStyle(
                            fontSize: 20,
                            fontWeight: FontWeight.w800,
                            color: Color(0xFF0F172A))),
                  ],
                ),
              ),
              const SizedBox(width: 18),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text('Completion rate',
                        style: TextStyle(
                            fontSize: 12.5, color: Color(0xFF64748B))),
                    const SizedBox(height: 4),
                    Text('${_n(_summary, 'completed')} of ${_n(_summary, 'total')} tasks complete',
                        style: const TextStyle(
                            fontSize: 14,
                            fontWeight: FontWeight.w600,
                            color: Color(0xFF0F172A))),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(
                child: _tile('Overdue', _n(_summary, 'overdue'),
                    const Color(0xFFDC2626), Icons.warning_amber_rounded),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: _tile('Due in 7 days', _n(_summary, 'due_this_week'),
                    const Color(0xFFD97706), Icons.schedule),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _tile(String label, int value, Color colour, IconData icon) =>
      Container(
        padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 12),
        decoration: BoxDecoration(
          color: colour.withAlpha(20),
          borderRadius: BorderRadius.circular(10),
          border: Border.all(color: colour.withAlpha(60)),
        ),
        child: Row(
          children: [
            Icon(icon, size: 20, color: colour),
            const SizedBox(width: 10),
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('$value',
                    style: TextStyle(
                        fontSize: 19,
                        fontWeight: FontWeight.w800,
                        color: colour)),
                Text(label,
                    style: const TextStyle(
                        fontSize: 11, color: Color(0xFF475569))),
              ],
            ),
          ],
        ),
      );

  Widget _statusBreakdown() {
    final total = _n(_summary, 'total');
    final rows = [
      ('Not Started', _n(_summary, 'not_started'), const Color(0xFF64748B)),
      ('In Progress', _n(_summary, 'in_progress'), const Color(0xFFD97706)),
      ('Completed', _n(_summary, 'completed'), const Color(0xFF16A34A)),
    ];
    return _card(
      title: 'Status distribution',
      child: Column(children: rows.map((r) => _bar(r.$1, r.$2, total, r.$3)).toList()),
    );
  }

  Widget _priorityBreakdown() {
    final total = _n(_summary, 'total');
    final rows = [
      ('High', _n(_priority, 'High'), const Color(0xFFDC2626)),
      ('Medium', _n(_priority, 'Medium'), const Color(0xFFD97706)),
      ('Low', _n(_priority, 'Low'), const Color(0xFF0EA5E9)),
    ];
    return _card(
      title: 'Priority distribution',
      child: Column(children: rows.map((r) => _bar(r.$1, r.$2, total, r.$3)).toList()),
    );
  }

  Widget _bar(String label, int value, int total, Color colour) {
    final fraction = total > 0 ? value / total : 0.0;
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(
        children: [
          Row(
            children: [
              Expanded(
                child: Text(label,
                    style: const TextStyle(
                        fontSize: 12.5,
                        fontWeight: FontWeight.w600,
                        color: Color(0xFF334155))),
              ),
              Text('$value  (${total > 0 ? (fraction * 100).round() : 0}%)',
                  style: const TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w600,
                      color: Color(0xFF64748B))),
            ],
          ),
          const SizedBox(height: 6),
          ClipRRect(
            borderRadius: BorderRadius.circular(6),
            child: LinearProgressIndicator(
              value: fraction,
              minHeight: 8,
              backgroundColor: const Color(0xFFF1F5F9),
              valueColor: AlwaysStoppedAnimation(colour),
            ),
          ),
        ],
      ),
    );
  }

  Widget _checkpointCard() {
    final done = _n(_checkpoints, 'done');
    final total = _n(_checkpoints, 'total');
    final pct = _n(_checkpoints, 'progress');
    return _card(
      title: 'Checkpoint progress',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('$done of $total checkpoints closed',
              style: const TextStyle(
                  fontSize: 13.5,
                  fontWeight: FontWeight.w600,
                  color: Color(0xFF0F172A))),
          const SizedBox(height: 10),
          ClipRRect(
            borderRadius: BorderRadius.circular(6),
            child: LinearProgressIndicator(
              value: total > 0 ? done / total : 0,
              minHeight: 10,
              backgroundColor: const Color(0xFFF1F5F9),
              valueColor: const AlwaysStoppedAnimation(Color(0xFF2563EB)),
            ),
          ),
          const SizedBox(height: 6),
          Text('$pct% complete',
              style: const TextStyle(fontSize: 11.5, color: Color(0xFF64748B))),
        ],
      ),
    );
  }

  Widget _leadTable() => _card(
        title: 'Delivery by Team Lead',
        child: Column(
          children: _byLead.map((l) {
            final total = (l['total'] ?? 0) as int;
            final done = (l['completed'] ?? 0) as int;
            return Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(l['lead_name'].toString(),
                            style: const TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w600,
                                color: Color(0xFF0F172A))),
                      ),
                      Text('$done / $total done',
                          style: const TextStyle(
                              fontSize: 11.5, color: Color(0xFF64748B))),
                    ],
                  ),
                  const SizedBox(height: 6),
                  ClipRRect(
                    borderRadius: BorderRadius.circular(6),
                    child: LinearProgressIndicator(
                      value: total > 0 ? done / total : 0,
                      minHeight: 8,
                      backgroundColor: const Color(0xFFF1F5F9),
                      valueColor:
                          const AlwaysStoppedAnimation(Color(0xFF16A34A)),
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                      '${l['in_progress']} in progress · ${l['not_started']} not started',
                      style: const TextStyle(
                          fontSize: 10.5, color: Color(0xFF94A3B8))),
                ],
              ),
            );
          }).toList(),
        ),
      );

  Widget _workforceCard() {
    final w = _workforce!;
    return _card(
      title: 'Workforce composition',
      child: Row(
        children: [
          Expanded(child: _miniStat('${w['project_managers']}', 'Managers')),
          Expanded(child: _miniStat('${w['team_leads']}', 'Leads')),
          Expanded(child: _miniStat('${w['team_members']}', 'Members')),
          Expanded(child: _miniStat('${w['total']}', 'Total')),
        ],
      ),
    );
  }

  Widget _miniStat(String value, String label) => Column(
        children: [
          Text(value,
              style: const TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.w800,
                  color: Color(0xFF2563EB))),
          const SizedBox(height: 2),
          Text(label,
              style: const TextStyle(fontSize: 11, color: Color(0xFF64748B))),
        ],
      );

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
