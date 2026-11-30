import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import '../core/theme/app_theme.dart';
import '../features/session/presentation/session_bloc.dart';
import '../l10n/app_localizations.dart';
import 'di/app_dependencies.dart';
import 'router/app_router.dart';

class WisalApp extends StatefulWidget {
  const WisalApp({super.key, this.dependencies});
  final AppDependencies? dependencies;

  @override
  State<WisalApp> createState() => _WisalAppState();
}

class _WisalAppState extends State<WisalApp> {
  late final AppDependencies _dependencies;
  late final AppRouter _router;

  @override
  void initState() {
    super.initState();
    _dependencies = widget.dependencies ?? AppDependencies.create();
    _router = AppRouter(_dependencies.bloc);
    _dependencies.bloc.add(const SessionStarted());
  }

  @override
  void dispose() {
    _router.dispose();
    _dependencies.bloc.close();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => BlocProvider.value(
    value: _dependencies.bloc,
    child: MaterialApp.router(
      onGenerateTitle: (context) => AppLocalizations.of(context)!.appName,
      locale: const Locale('ar'),
      supportedLocales: AppLocalizations.supportedLocales,
      localizationsDelegates: const [
        AppLocalizations.delegate,
        GlobalMaterialLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
      ],
      theme: AppTheme.light,
      routerConfig: _router.router,
    ),
  );
}
