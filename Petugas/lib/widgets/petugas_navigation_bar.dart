import 'package:flutter/material.dart';

import '../app_theme.dart';

enum PetugasNavigationTab { dashboard, reports, account }

class PetugasNavigationBar extends StatelessWidget {
  const PetugasNavigationBar({
    super.key,
    required this.selectedTab,
    required this.onDashboard,
    required this.onReports,
    required this.onAccount,
  });

  final PetugasNavigationTab selectedTab;
  final VoidCallback onDashboard;
  final VoidCallback onReports;
  final VoidCallback onAccount;

  static const double _barHeight = 58;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 92,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          Positioned(
            left: 0,
            right: 0,
            bottom: 0,
            height: _barHeight,
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  begin: Alignment.centerLeft,
                  end: Alignment.centerRight,
                  colors: [AppTheme.headerPink, AppTheme.primaryPink],
                ),
                borderRadius: BorderRadius.zero,
                boxShadow: [
                  BoxShadow(
                    color: AppTheme.primaryPink.withValues(alpha: 0.18),
                    blurRadius: 12,
                    offset: const Offset(0, 4),
                  ),
                ],
              ),
            ),
          ),
          Positioned.fill(
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceEvenly,
              children: [
                _navigationItem(
                  PetugasNavigationTab.dashboard,
                  Icons.home_outlined,
                  'Dashboard',
                  onDashboard,
                ),
                _navigationItem(
                  PetugasNavigationTab.reports,
                  Icons.description_outlined,
                  'Laporan',
                  onReports,
                ),
                _navigationItem(
                  PetugasNavigationTab.account,
                  Icons.person_outline,
                  'Akun',
                  onAccount,
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _navigationItem(
    PetugasNavigationTab tab,
    IconData icon,
    String label,
    VoidCallback onTap,
  ) {
    final selected = selectedTab == tab;

    return Semantics(
      button: true,
      selected: selected,
      label: label,
      child: SizedBox(
        width: 56,
        height: _barHeight + 34,
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            customBorder: const CircleBorder(),
            onTap: onTap,
            child: SizedBox.expand(
              child: AnimatedAlign(
                duration: const Duration(milliseconds: 260),
                curve: Curves.easeOutCubic,
                alignment: selected
                    ? const Alignment(0, -0.35)
                    : Alignment.bottomCenter,
                child: SizedBox(
                  height: _barHeight,
                  child: Center(
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 260),
                      curve: Curves.easeOutCubic,
                      width: selected ? 56 : 48,
                      height: selected ? 56 : 48,
                      padding: EdgeInsets.all(selected ? 4 : 0),
                      decoration: BoxDecoration(
                        color: selected ? Colors.white : Colors.transparent,
                        shape: BoxShape.circle,
                        boxShadow: selected
                            ? [
                                BoxShadow(
                                  color: AppTheme.primaryPink.withValues(
                                    alpha: 0.2,
                                  ),
                                  blurRadius: 14,
                                  offset: const Offset(0, 5),
                                ),
                              ]
                            : null,
                      ),
                      child: AnimatedContainer(
                        duration: const Duration(milliseconds: 260),
                        decoration: BoxDecoration(
                          color: selected
                              ? AppTheme.primaryPink
                              : Colors.transparent,
                          shape: BoxShape.circle,
                          border: selected
                              ? Border.all(
                                  color: const Color(0xFF00B8FF),
                                  width: 2,
                                )
                              : null,
                        ),
                        child: Center(
                          child: Icon(icon, color: Colors.white, size: 30),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
