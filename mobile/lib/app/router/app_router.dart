import 'dart:async';

import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter/material.dart';

import '../../features/session/domain/session.dart';
import '../../features/session/presentation/session_bloc.dart';

abstract final class AppRoutes {
  static const splash = '/splash';
  static const role = '/role';
  static const retry = '/retry';
  static const studentLogin = '/student/login';
  static const studentHome = '/student/home';
  static const patientLogin = '/patient/login';
  static const patientHome = '/patient/home';
}

final class AppRouter {
  AppRouter(SessionBloc bloc) : _refresh = _BlocRefresh(bloc) {
    router = GoRouter(
      initialLocation: AppRoutes.splash,
      refreshListenable: _refresh,
      errorBuilder: (_, _) => const _TemporaryPage('الصفحة غير موجودة'),
      redirect: (_, state) {
        final current = bloc.state;
        final path = state.uri.path;
        if (current is SessionInitial ||
            current is SessionRestoring ||
            current is SessionSigningOut) {
          return path == AppRoutes.splash ? null : AppRoutes.splash;
        }
        if (current is SessionRestorationFailure) {
          return path == AppRoutes.retry ? null : AppRoutes.retry;
        }
        if (current is SessionAuthenticated) {
          final home = current.identity.role == UserRole.student
              ? AppRoutes.studentHome
              : AppRoutes.patientHome;
          return path == home ? null : home;
        }
        final unauth = current as SessionUnauthenticated;
        if (path == AppRoutes.role && unauth.selectedRole != null) {
          return unauth.selectedRole == UserRole.student
              ? AppRoutes.studentLogin
              : AppRoutes.patientLogin;
        }
        if (path == AppRoutes.splash || path == AppRoutes.retry) {
          return switch (unauth.selectedRole) {
            UserRole.student => AppRoutes.studentLogin,
            UserRole.patient => AppRoutes.patientLogin,
            null => AppRoutes.role,
          };
        }
        if (path == AppRoutes.studentHome || path == AppRoutes.patientHome) {
          return AppRoutes.role;
        }
        if (path == AppRoutes.studentLogin &&
            unauth.selectedRole != UserRole.student) {
          return AppRoutes.role;
        }
        if (path == AppRoutes.patientLogin &&
            unauth.selectedRole != UserRole.patient) {
          return AppRoutes.role;
        }
        if (path != AppRoutes.role &&
            path != AppRoutes.studentLogin &&
            path != AppRoutes.patientLogin) {
          return AppRoutes.role;
        }
        return null;
      },
      routes: [
        GoRoute(
          path: AppRoutes.splash,
          builder: (_, _) => const _TemporaryPage('جارٍ استعادة الجلسة…'),
        ),
        GoRoute(
          path: AppRoutes.role,
          builder: (_, _) => const RoleSelectionPage(),
        ),
        GoRoute(
          path: AppRoutes.retry,
          builder: (_, _) => const RestorationRetryPage(),
        ),
        GoRoute(
          path: AppRoutes.studentLogin,
          builder: (_, _) => const StudentEntryPage(),
        ),
        GoRoute(
          path: AppRoutes.studentHome,
          builder: (_, _) => const StudentHomePage(),
        ),
        GoRoute(
          path: AppRoutes.patientLogin,
          builder: (_, _) => const PatientEntryPage(),
        ),
        GoRoute(
          path: AppRoutes.patientHome,
          builder: (_, _) => const PatientHomePage(),
        ),
      ],
    );
  }

  final _BlocRefresh _refresh;
  late final GoRouter router;
  void dispose() {
    router.dispose();
    _refresh.dispose();
  }
}

final class _BlocRefresh extends ChangeNotifier {
  _BlocRefresh(SessionBloc bloc) {
    _subscription = bloc.stream.listen((_) => notifyListeners());
  }
  late final StreamSubscription<SessionState> _subscription;
  @override
  void dispose() {
    _subscription.cancel();
    super.dispose();
  }
}

class _TemporaryPage extends StatelessWidget {
  const _TemporaryPage(this.message);
  final String message;
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('وِصال')),
    body: Center(child: Text(message)),
  );
}

class RoleSelectionPage extends StatelessWidget {
  const RoleSelectionPage({super.key});
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('وِصال')),
    body: Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Text('اختر دورك للمتابعة'),
          ElevatedButton(
            onPressed: () => context.read<SessionBloc>().add(
              const SessionRoleSelected(UserRole.student),
            ),
            child: const Text('طالب'),
          ),
          ElevatedButton(
            onPressed: () => context.read<SessionBloc>().add(
              const SessionRoleSelected(UserRole.patient),
            ),
            child: const Text('مريض'),
          ),
          BlocBuilder<SessionBloc, SessionState>(
            builder: (_, state) =>
                state is SessionUnauthenticated && state.notice != null
                ? Text(state.notice!)
                : const SizedBox.shrink(),
          ),
        ],
      ),
    ),
  );
}

class StudentEntryPage extends StatelessWidget {
  const StudentEntryPage({super.key});
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('دخول الطالب'),
      leading: BackButton(
        onPressed: () =>
            context.read<SessionBloc>().add(const SessionRoleSelected(null)),
      ),
    ),
    body: Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Text('شاشة تسجيل الدخول الفعلية ستُنفذ في M1-A.'),
          TextButton(
            onPressed: () {
              context.read<SessionBloc>().add(const SessionRoleSelected(null));
            },
            child: const Text('العودة إلى اختيار الدور'),
          ),
        ],
      ),
    ),
  );
}

class PatientEntryPage extends StatelessWidget {
  const PatientEntryPage({super.key});
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('دخول المريض'),
      leading: BackButton(
        onPressed: () =>
            context.read<SessionBloc>().add(const SessionRoleSelected(null)),
      ),
    ),
    body: Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Text('تطوير واجهات المريض يأتي بعد إكمال ميزات الطالب.'),
          TextButton(
            onPressed: () => context.read<SessionBloc>().add(
              const SessionRoleSelected(null),
            ),
            child: const Text('العودة إلى اختيار الدور'),
          ),
        ],
      ),
    ),
  );
}

class RestorationRetryPage extends StatelessWidget {
  const RestorationRetryPage({super.key});
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('تعذر استعادة الجلسة')),
    body: Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          BlocBuilder<SessionBloc, SessionState>(
            builder: (_, state) => Text(
              state is SessionRestorationFailure
                  ? state.failure.message
                  : 'حاول مجددًا',
            ),
          ),
          ElevatedButton(
            onPressed: () =>
                context.read<SessionBloc>().add(const SessionRetryRequested()),
            child: const Text('إعادة المحاولة'),
          ),
          TextButton(
            onPressed: () => context.read<SessionBloc>().add(
              const SessionRoleSelected(UserRole.student),
            ),
            child: const Text('اختيار الطالب ومسح الجلسة القديمة'),
          ),
        ],
      ),
    ),
  );
}

class StudentHomePage extends StatelessWidget {
  const StudentHomePage({super.key});
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('مساحة الطالب المؤقتة')),
    body: Center(
      child: ElevatedButton(
        onPressed: () =>
            context.read<SessionBloc>().add(const SessionLogoutRequested()),
        child: const Text('تسجيل الخروج'),
      ),
    ),
  );
}

class PatientHomePage extends StatelessWidget {
  const PatientHomePage({super.key});
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('مساحة المريض المؤقتة')),
    body: Center(
      child: ElevatedButton(
        onPressed: () =>
            context.read<SessionBloc>().add(const SessionLogoutRequested()),
        child: const Text('تسجيل الخروج'),
      ),
    ),
  );
}
