import 'package:flutter/foundation.dart';
import 'package:get_it/get_it.dart';

import '../../core/network/api_client.dart';
import '../../core/network/api_config.dart';
import '../../core/storage/installation_id.dart';
import '../../core/storage/secure_store.dart';
import '../../core/storage/session_record.dart';
import '../../features/session/data/role_guard.dart';
import '../../features/session/data/session_repository_impl.dart';
import '../../features/session/domain/session.dart';
import '../../features/session/presentation/session_bloc.dart';
import 'session_scope.dart';

/// The sole composition root. Feature classes receive constructor arguments.
final class AppDependencies {
  AppDependencies._(this.services, this.bloc);

  final GetIt services;
  final SessionBloc bloc;

  factory AppDependencies.create({
    SecureKeyValueStore? secureStore,
    ApiClient Function(ApiConfig, RoleGuard)? clientFactory,
    String? apiBaseUrl,
  }) {
    final services = GetIt.asNewInstance();
    final store = secureStore ?? FlutterSecureKeyValueStore();
    services.registerSingleton<SecureKeyValueStore>(store);
    services.registerSingleton(SessionRecordStore(store));
    services.registerSingleton(InstallationId(store));
    final guard = RoleGuard();
    services.registerSingleton(guard);
    final base = apiBaseUrl ?? const String.fromEnvironment('API_BASE_URL');
    ApiClient? client;
    if (base.isNotEmpty) {
      final config = ApiConfig.parse(base, isRelease: kReleaseMode);
      services.registerSingleton(config);
      client =
          clientFactory?.call(config, guard) ??
          ApiClient(config: config, protectedPolicy: guard);
      services.registerSingleton(client);
    }
    final repository = SessionRepositoryImpl(
      records: services<SessionRecordStore>(),
      guard: guard,
      api: client,
    );
    services.registerSingleton<SessionRepository>(repository);
    final scopes = SessionScopeManager(services);
    services.registerSingleton(scopes);
    final bloc = SessionBloc(repository, scopes);
    services.registerSingleton(bloc);
    return AppDependencies._(services, bloc);
  }
}
