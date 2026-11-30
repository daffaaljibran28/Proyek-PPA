import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'theme.dart';
import 'widgets/navbar.dart';
import 'auth/login.dart';
import 'email_verification/email_verification_screen.dart';
import 'email_verification/email_verification_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await UserSession.restore();
  final storedUser = UserSession.currentUser;
  final hasUnverifiedSession = storedUser != null &&
      storedUser['role'] == 'pengguna' &&
      storedUser['email_verified_at'] == null;
  final unverifiedEmail =
      hasUnverifiedSession ? storedUser['email']?.toString() : null;
  if (hasUnverifiedSession) {
    await UserSession.clear();
  }
  runApp(MyApp(unverifiedEmail: unverifiedEmail));
}

class MyApp extends StatelessWidget {
  const MyApp({this.unverifiedEmail, super.key});

  final String? unverifiedEmail;

  Widget _homePage() {
    final user = UserSession.currentUser;
    if (user == null) return const Login();
    if (user['role'] == 'pengguna' && user['email_verified_at'] == null) {
      final email = user['email']?.toString();
      if (email != null && email.isNotEmpty) {
        return EmailVerificationScreen(
          email: email,
          service: EmailVerificationService(baseUrl: AppTheme.apiUrl),
          loginBuilder: (_) => const Login(),
        );
      }
      return const Login();
    }
    return const NavbarPage();
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'PPA',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        scaffoldBackgroundColor: AppTheme.bgLight,
        textTheme:
            GoogleFonts.plusJakartaSansTextTheme(Theme.of(context).textTheme),
      ),
      routes: {
        '/home': (context) => _homePage(),
        '/login': (context) => const Login(),
      },
      // Aplikasi terbuka langsung di Halaman Login saat awal dibuka
      home: unverifiedEmail != null
          ? EmailVerificationScreen(
              email: unverifiedEmail!,
              service: EmailVerificationService(baseUrl: AppTheme.apiUrl),
              loginBuilder: (_) => const Login(),
            )
          : _homePage(),
    );
  }
}
