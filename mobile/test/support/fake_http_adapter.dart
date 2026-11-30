import 'dart:typed_data';

import 'package:dio/dio.dart';

typedef AdapterReply =
    Future<ResponseBody> Function(
      RequestOptions request,
      Future<void>? cancelFuture,
    );

final class FakeHttpAdapter implements HttpClientAdapter {
  FakeHttpAdapter(this.reply);

  final AdapterReply reply;
  final List<RequestOptions> requests = [];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) {
    requests.add(options);
    return reply(options, cancelFuture);
  }

  @override
  void close({bool force = false}) {}
}

ResponseBody jsonReply(
  String body, {
  int status = 200,
  Map<String, List<String>> headers = const {},
}) => ResponseBody.fromString(
  body,
  status,
  headers: {
    Headers.contentTypeHeader: ['application/json'],
    ...headers,
  },
);
