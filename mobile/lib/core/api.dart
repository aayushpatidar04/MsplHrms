import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:uuid/uuid.dart';

import 'config.dart';
import 'secure_store.dart';

class ApiException implements Exception {
  ApiException(this.message, {this.code = 'ERROR', this.status, this.fields = const {}});

  final String message;
  final String code;
  final int? status;
  final Map<String, String> fields;

  /// No answer from the server: the request may be queued and tried again.
  bool get offline => status == null;

  factory ApiException.from(DioException e) {
    final body = e.response?.data;
    if (body is Map && body['error'] is Map) {
      final error = body['error'] as Map;
      final fields = <String, String>{};
      if (error['fields'] is Map) {
        (error['fields'] as Map).forEach((k, v) => fields['$k'] = v is List && v.isNotEmpty ? '${v.first}' : '$v');
      }
      return ApiException('${fields.values.firstOrNull ?? error['message']}', code: '${error['code']}', status: e.response?.statusCode, fields: fields);
    }
    if (e.response != null) return ApiException('The server answered with an error (${e.response!.statusCode}).', status: e.response!.statusCode);
    return ApiException('No connection. Check your internet and try again.');
  }

  @override
  String toString() => message;
}

class Api {
  Api(this._store, {Dio? dio}) : dio = dio ?? Dio(BaseOptions(baseUrl: Config.api, connectTimeout: const Duration(seconds: 12), receiveTimeout: const Duration(seconds: 30))) {
    this.dio.interceptors.add(InterceptorsWrapper(
      onRequest: (o, next) async {
        final token = await _store.token();
        if (token != null) o.headers['Authorization'] = 'Bearer $token';
        o.headers['Accept'] = 'application/json';
        next.next(o);
      },
      onError: (e, next) {
        if (e.response?.statusCode == 401 && !e.requestOptions.path.startsWith('/auth/')) onSignedOut?.call();
        next.next(e);
      },
    ));
  }

  final Dio dio;
  final SecureStore _store;

  /// Token expired or revoked on the server.
  void Function()? onSignedOut;

  Future<dynamic> get(String path, [Map<String, dynamic>? query]) => _run(() => dio.get(path, queryParameters: query));

  Future<dynamic> post(String path, [Object? body, String? key]) =>
      _run(() => dio.post(path, data: body, options: Options(headers: {'Idempotency-Key': key ?? const Uuid().v4()})));

  Future<dynamic> put(String path, Object body) => _run(() => dio.put(path, data: body));
  Future<dynamic> patch(String path) => _run(() => dio.patch(path));

  /// Files keep the server's access checks; they are written to the app's private temporary folder.
  Future<void> download(String url, String to) async {
    try {
      await dio.download(url.startsWith('http') ? url : '${Config.api}$url', to);
    } on DioException catch (e) {
      throw ApiException.from(e);
    }
  }

  /// Returns the whole envelope: data plus meta.
  Future<dynamic> _run(Future<Response<dynamic>> Function() call) async {
    try {
      return (await call()).data;
    } on DioException catch (e) {
      throw ApiException.from(e);
    }
  }
}

final secureStoreProvider = Provider((_) => SecureStore());
final apiProvider = Provider((ref) => Api(ref.watch(secureStoreProvider)));
