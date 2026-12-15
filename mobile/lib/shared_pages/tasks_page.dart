import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:remoco_app/services/api_constants.dart';
import 'package:remoco_app/services/api_http.dart' as http;

/// Task list for every role.
///
/// The server scopes the list from the bearer token — a company sees all of its
/// tasks, a manager the ones they created, a lead the ones delegated to them,
/// and a member the ones they are assigned to — so this one page serves all four
/// dashboards without taking the role as a parameter.
class TasksPage extends StatefulWidget {
  const TasksPage({super.key});

  @override
  State<TasksPage> createState() => _TasksPageState();
}

class _TasksPageState extends State<TasksPage> {
  static const _accent = Color(0xFF2563EB);

  List<Map<String, dynamic>> _tasks = [];
  bool _loading = true;
  String? _error;
  String _scope = '';
  String _filter = 'All';

  static const _filters = ['All', 'Not Started', 'In Progress', 'Completed'];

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
          .get(Uri.parse('http://$apiHost/remoco_app/api/get_tasks.php'))
          .timeout(const Duration(seconds: 20));
      final data = json.decode(res.body);
      if (!mounted) return;
      if (data['status'] == 'success') {
        setState(() {
          _tasks = List<Map<String, dynamic>>.from(data['tasks'] ?? []);
          _scope = (data['scope'] ?? '').toString();
          _loading = false;
        });
      } else {
        setState(() {
          _error = data['message']?.toString() ?? 'Could not load tasks.';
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

  List<Map<String, dynamic>> get _visible => _filter == 'All'
      ? _tasks
      : _tasks.where((t) => t['task_status'] == _filter).toList();

  int _countFor(String f) =>
      f == 'All' ? _tasks.length : _tasks.where((t) => t['task_status'] == f).length;

  Color _statusColour(String s) => switch (s) {
        'Completed' => const Color(0xFF16A34A),
        'In Progress' => const Color(0xFFD97706),
        _ => const Color(0xFF64748B),
      };

  Color _priorityColour(String p) => switch (p) {
        'High' => const Color(0xFFDC2626),
        'Medium' => const Color(0xFFD97706),
        _ => const Color(0xFF0EA5E9),
      };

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
        title: const Text('Tasks',
            style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
        actions: [
          IconButton(
            icon: const Icon(Icons.refresh, color: Colors.white),
            onPressed: _load,
            tooltip: 'Refresh',
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? _ErrorState(message: _error!, onRetry: _load)
              : Column(
                  children: [
                    _filterBar(),
                    Expanded(
                      child: _visible.isEmpty
                          ? const _EmptyState()
                          : RefreshIndicator(
                              onRefresh: _load,
                              child: ListView.builder(
                                padding: const EdgeInsets.fromLTRB(12, 4, 12, 16),
                                itemCount: _visible.length,
                                itemBuilder: (_, i) => _taskCard(_visible[i]),
                              ),
                            ),
                    ),
                  ],
                ),
    );
  }

  Widget _filterBar() {
    return Container(
      color: Colors.white,
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (_scope.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Text(
                _scope == 'company'
                    ? 'All company tasks'
                    : 'Scoped to your role: $_scope',
                style: const TextStyle(fontSize: 12, color: Color(0xFF64748B)),
              ),
            ),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: _filters.map((f) {
                final selected = f == _filter;
                return Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text('$f (${_countFor(f)})'),
                    selected: selected,
                    onSelected: (_) => setState(() => _filter = f),
                    selectedColor: _accent,
                    backgroundColor: const Color(0xFFF1F5F9),
                    labelStyle: TextStyle(
                      color: selected ? Colors.white : const Color(0xFF334155),
                      fontWeight: FontWeight.w600,
                      fontSize: 12,
                    ),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(20),
                      side: const BorderSide(color: Color(0xFFE2E8F0)),
                    ),
                  ),
                );
              }).toList(),
            ),
          ),
        ],
      ),
    );
  }

  Widget _taskCard(Map<String, dynamic> t) {
    final status = (t['task_status'] ?? '').toString();
    final priority = (t['task_priority'] ?? '').toString();
    final overdue = t['is_overdue'] == true;
    final total = (t['checkpoint_total'] ?? 0) as int;
    final done = (t['checkpoint_done'] ?? 0) as int;
    final members = List<String>.from(t['members'] ?? const []);

    return Card(
      margin: const EdgeInsets.symmetric(vertical: 6),
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(12),
        side: const BorderSide(color: Color(0xFFE2E8F0)),
      ),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(
                    (t['title'] ?? '').toString(),
                    style: const TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w700,
                      color: Color(0xFF0F172A),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                _pill(priority, _priorityColour(priority)),
              ],
            ),
            if ((t['task_description'] ?? '').toString().isNotEmpty) ...[
              const SizedBox(height: 6),
              Text(
                t['task_description'].toString(),
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 12.5, color: Color(0xFF64748B)),
              ),
            ],
            const SizedBox(height: 10),
            Row(
              children: [
                _pill(status, _statusColour(status)),
                const SizedBox(width: 8),
                Icon(Icons.event_outlined,
                    size: 14,
                    color: overdue ? const Color(0xFFDC2626) : const Color(0xFF94A3B8)),
                const SizedBox(width: 4),
                Text(
                  _formatDate(t['due_date']?.toString()),
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: overdue ? FontWeight.w700 : FontWeight.w500,
                    color: overdue ? const Color(0xFFDC2626) : const Color(0xFF64748B),
                  ),
                ),
                if (overdue) ...[
                  const SizedBox(width: 6),
                  const Text('OVERDUE',
                      style: TextStyle(
                          fontSize: 10,
                          fontWeight: FontWeight.w800,
                          color: Color(0xFFDC2626))),
                ],
              ],
            ),
            if (total > 0) ...[
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: ClipRRect(
                      borderRadius: BorderRadius.circular(6),
                      child: LinearProgressIndicator(
                        value: done / total,
                        minHeight: 7,
                        backgroundColor: const Color(0xFFE2E8F0),
                        valueColor: AlwaysStoppedAnimation(_statusColour(status)),
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Text('$done/$total checkpoints',
                      style: const TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: Color(0xFF475569))),
                ],
              ),
            ],
            const SizedBox(height: 10),
            Wrap(
              spacing: 14,
              runSpacing: 4,
              children: [
                if ((t['team_lead_name'] ?? '').toString().isNotEmpty)
                  _meta(Icons.engineering_outlined, t['team_lead_name'].toString()),
                if ((t['assigned_by_name'] ?? '').toString().isNotEmpty)
                  _meta(Icons.badge_outlined, t['assigned_by_name'].toString()),
                if (members.isNotEmpty)
                  _meta(Icons.group_outlined, members.join(', ')),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _pill(String text, Color colour) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
        decoration: BoxDecoration(
          color: colour.withAlpha(26),
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: colour.withAlpha(77)),
        ),
        child: Text(text,
            style: TextStyle(
                fontSize: 10.5, fontWeight: FontWeight.w700, color: colour)),
      );

  Widget _meta(IconData icon, String text) => Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 13, color: const Color(0xFF94A3B8)),
          const SizedBox(width: 4),
          ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 210),
            child: Text(text,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 11.5, color: Color(0xFF475569))),
          ),
        ],
      );
}

class _EmptyState extends StatelessWidget {
  const _EmptyState();

  @override
  Widget build(BuildContext context) => const Center(
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(Icons.task_outlined, size: 52, color: Color(0xFF94A3B8)),
            SizedBox(height: 12),
            Text('No tasks in this view',
                style: TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w600,
                    color: Color(0xFF334155))),
          ],
        ),
      );
}

class _ErrorState extends StatelessWidget {
  const _ErrorState({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Center(
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            const Icon(Icons.cloud_off_outlined,
                size: 52, color: Color(0xFF94A3B8)),
            const SizedBox(height: 12),
            Text(message,
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 14, color: Color(0xFF475569))),
            const SizedBox(height: 14),
            FilledButton.icon(
              onPressed: onRetry,
              icon: const Icon(Icons.refresh),
              label: const Text('Try again'),
            ),
          ],
        ),
      );
}
