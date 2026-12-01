import 'package:flutter/material.dart';
import '../theme.dart';
import '../screens/home_screen.dart';
import '../screens/riwayat_screen.dart';
import '../screens/profil_screen.dart';

class NavbarPage extends StatefulWidget {
  final int initialIndex;
  const NavbarPage({super.key, this.initialIndex = 0});

  @override
  State<NavbarPage> createState() => _NavbarPageState();
}

class _NavbarPageState extends State<NavbarPage> {
  static const double _barHeight = 58;
  late int _index;

  @override
  void initState() {
    super.initState();
    _index = widget.initialIndex;
  }

  @override
  Widget build(BuildContext context) {
    Widget content;
    if (_index == 0) {
      content = HomePage(onTabChange: (i) => setState(() => _index = i));
    } else if (_index == 1) {
      content = const RiwayatPage();
    } else {
      content = const ProfilPage();
    }

    return Scaffold(
      body: content,
      bottomNavigationBar: SizedBox(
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
                  _navItem(0, Icons.home_outlined, 'Beranda'),
                  _navItem(1, Icons.description_outlined, 'Riwayat'),
                  _navItem(2, Icons.person_outline, 'Profil'),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _navItem(int index, IconData icon, String label) {
    final selected = _index == index;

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
            onTap: () => setState(() => _index = index),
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
                          child: Icon(
                            icon,
                            color: Colors.white,
                            size: 30,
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
      ),
    );
  }
}
