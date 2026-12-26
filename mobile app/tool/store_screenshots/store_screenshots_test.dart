// Renders the App Store screenshots: the real screens, filled with showcase
// data, framed in a device on a brand background.
//
//   flutter test tool/store_screenshots/store_screenshots_test.dart
//
// Output goes to store_Screenshots/maqam/<device>/ (framed) and
// store_Screenshots/maqam/raw/<device>/ (the bare screen at device size).
import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:maqam_app/app/app.dart';
import 'package:maqam_app/core/push/push_messaging.dart';
import 'package:maqam_app/core/security/app_lock.dart';
import 'package:maqam_app/core/security/biometric_authenticator.dart';
import 'package:maqam_app/core/session/auth_session.dart';
import 'package:maqam_app/core/session/quick_sign_in.dart';
import 'package:maqam_app/core/session/session_provider.dart';
import 'package:maqam_app/core/storage/key_value_store.dart';
import 'package:maqam_app/features/account/data/api_account_repository.dart';
import 'package:maqam_app/features/addresses/data/api_address_book_repository.dart';
import 'package:maqam_app/features/auth/data/api_auth_repository.dart';
import 'package:maqam_app/features/auth/data/phone_change_repository.dart';
import 'package:maqam_app/features/cart/data/api_cart_repository.dart';
import 'package:maqam_app/features/cart/presentation/payment_screen.dart';
import 'package:maqam_app/features/catalog/data/api_catalog_repository.dart';
import 'package:maqam_app/features/content/data/api_content_repository.dart';
import 'package:maqam_app/features/loyalty/data/api_loyalty_repository.dart';
import 'package:maqam_app/features/merchant/data/api_merchant_repository.dart';
import 'package:maqam_app/features/notifications/data/api_notifications_repository.dart';
import 'package:maqam_app/features/orders/data/api_orders_repository.dart';
import 'package:maqam_app/features/scan/data/api_scan_repository.dart';
import 'package:maqam_app/features/scan/presentation/camera_view.dart';
import 'package:maqam_app/features/seminars/data/api_seminar_repository.dart';

import '../../test/support/test_app.dart';
import 'mockup.dart';
import 'showcase_data.dart';

const _outDir = 'store_Screenshots/maqam';
const _session = AuthSession(token: 'showcase', fullName: 'أحمد علي', phone: '01012345678');

class _Scene {
  const _Scene(this.file, this.title, this.subtitle, this.open, {this.darkTop = false});

  final String file;
  final String title;
  final String subtitle;
  final Future<void> Function(WidgetTester tester) open;
  final bool darkTop;
}

Future<void> _tapText(WidgetTester tester, String text) async {
  await tester.tap(find.text(text).first);
  await tester.pumpAndSettle();
}

/// The camera: a product photo with a pack's QR label held up to the lens.
Widget _camera({required ValueChanged<String> onCode, required bool torchOn, required bool paused}) {
  return Stack(
    fit: StackFit.expand,
    children: [
      Image.network(img('switch_black.jpg'), fit: BoxFit.cover),
      const ColoredBox(color: Color(0x66000000)),
      Center(
        child: FractionallySizedBox(
          widthFactor: 0.44,
          child: AspectRatio(
            aspectRatio: 1,
            child: DecoratedBox(
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(10),
                boxShadow: const [BoxShadow(color: Color(0x80000000), blurRadius: 24, offset: Offset(0, 10))],
              ),
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: CustomPaint(painter: QrPatternPainter()),
              ),
            ),
          ),
        ),
      ),
    ],
  );
}

final _scenes = <_Scene>[
  _Scene('01_home', 'نقاطك ومكافآتك في مكان واحد', 'رصيدك ومستواك وأحدث المنتجات أمامك', (tester) async {}),
  _Scene('02_scan', 'امسح الكود واكسب نقاطاً فوراً', 'امسح كود العبوة لتُضاف النقاط إلى رصيدك', (tester) async {
    await tester.tap(find.byTooltip('مسح كود').first);
    await tester.pumpAndSettle();
  }, darkTop: true),
  _Scene('03_wallet', 'كل مسح يقرّبك من رتبة أعلى', 'تابع رصيدك ورتبتك وسجل نقاطك', (tester) async {
    await openTab(tester, 'المحفظة');
  }),
  _Scene('04_wheel', 'جرّب حظك في عجلة الحظ', 'اربح نقاطاً وخصومات وهدايا', (tester) async {
    await _tapText(tester, 'عجلة الحظ');
  }, darkTop: true),
  _Scene('05_store', 'تسوّق منتجات مقام بسهولة', 'مفاتيح وبرايز وقواطع وكابلات أصلية', (tester) async {
    await openTab(tester, 'المتجر');
  }),
  _Scene('06_order', 'تابع طلبك خطوة بخطوة', 'من تأكيد الطلب حتى باب بيتك', (tester) async {
    await _tapText(tester, 'طلباتي');
    await _tapText(tester, 'MQ-20261208-4417');
  }),
  _Scene('07_product', 'تفاصيل واضحة لكل منتج', 'السعر والمخزون والخيارات قبل أن تطلب', (tester) async {
    await openTab(tester, 'المتجر');
    await _tapText(tester, 'مفتاح مجوز أسود بإطار ذهبي');
  }),
  _Scene('08_rewards', 'استبدل نقاطك بمكافآت', 'استخدم مكافآتك كخصم في السلة', (tester) async {
    await _tapText(tester, 'مكافآتي');
  }),
];

Future<void> _loadFonts() async {
  ByteData read(String path) => ByteData.sublistView(File(path).readAsBytesSync());
  final plex = FontLoader('IBM Plex Sans Arabic');
  for (final weight in ['Regular', 'Medium', 'SemiBold', 'Bold']) {
    plex.addFont(Future.value(read('assets/fonts/IBMPlexSansArabic-$weight.ttf')));
  }
  await plex.load();
  final flutterRoot =
      Platform.environment['FLUTTER_ROOT'] ??
      File(Platform.resolvedExecutable).parent.parent.parent.parent.parent.parent.path;
  await (FontLoader(
    'MaterialIcons',
  )..addFont(Future.value(read('$flutterRoot/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf')))).load();
}

/// Serves tool/store_screenshots/images so Image.network has real photos.
Future<HttpServer> _imageServer() async {
  final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
  server.listen((request) async {
    final file = File('tool/store_screenshots/images${request.uri.path}');
    if (file.existsSync()) {
      request.response.headers.contentType = request.uri.path.endsWith('.png')
          ? ContentType('image', 'png')
          : ContentType('image', 'jpeg');
      request.response.add(await file.readAsBytes());
    } else {
      request.response.statusCode = HttpStatus.notFound;
    }
    await request.response.close();
  });
  return server;
}

/// Loads every image on screen for real, so none is left as a placeholder.
Future<void> _settleImages(WidgetTester tester) async {
  for (var round = 0; round < 3; round++) {
    final providers = <(ImageProvider, BuildContext)>[];
    for (final element in find.byType(Image, skipOffstage: false).evaluate()) {
      providers.add(((element.widget as Image).image, element));
    }
    for (final element in find.byType(DecoratedBox, skipOffstage: false).evaluate()) {
      final decoration = (element.widget as DecoratedBox).decoration;
      if (decoration is BoxDecoration && decoration.image != null) {
        providers.add((decoration.image!.image, element));
      }
    }
    await tester.runAsync(() async {
      for (final (provider, context) in providers) {
        await precacheImage(
          provider,
          context,
          onError: (_, _) {},
        ).timeout(const Duration(seconds: 5), onTimeout: () {});
      }
      await Future<void>.delayed(const Duration(milliseconds: 50));
    });
    await tester.pumpAndSettle();
  }
}

Future<Uint8List> _capture(WidgetTester tester) async {
  final view = tester.binding.renderViews.first;
  final layer = view.debugLayer! as OffsetLayer;
  return (await tester.runAsync(() async {
    final image = await layer.toImage(view.paintBounds);
    final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
    image.dispose();
    return bytes!.buffer.asUint8List();
  }))!;
}

void _setView(WidgetTester tester, Size physical, double ratio, {double top = 0, double bottom = 0}) {
  tester.view.physicalSize = physical;
  tester.view.devicePixelRatio = ratio;
  tester.view.padding = FakeViewPadding(top: top * ratio, bottom: bottom * ratio);
  tester.view.viewPadding = FakeViewPadding(top: top * ratio, bottom: bottom * ratio);
}

Future<void> _pumpShowcaseApp(WidgetTester tester) async {
  await tester.pumpWidget(
    ProviderScope(
      retry: (retryCount, error) => null,
      overrides: [
        loyaltyRepositoryProvider.overrideWithValue(ShowcaseLoyalty()),
        cartRepositoryProvider.overrideWithValue(FakeCart()),
        scanRepositoryProvider.overrideWithValue(ShowcaseScan()),
        ordersRepositoryProvider.overrideWithValue(ShowcaseOrders()),
        notificationsRepositoryProvider.overrideWithValue(ShowcaseNotifications()),
        pushMessagingProvider.overrideWithValue(FakePush()),
        contentRepositoryProvider.overrideWithValue(FakeContent()),
        accountRepositoryProvider.overrideWithValue(FakeAccount()),
        addressBookRepositoryProvider.overrideWithValue(FakeAddressBook()),
        merchantRepositoryProvider.overrideWithValue(FakeMerchant()),
        phoneChangeRepositoryProvider.overrideWithValue(FakePhoneChange()),
        seminarRepositoryProvider.overrideWithValue(FakeSeminars()..live = false),
        cameraViewBuilderProvider.overrideWithValue(_camera),
        paymentPageBuilderProvider.overrideWithValue(fakePaymentPage),
        inAppPaymentSupportedProvider.overrideWithValue(true),
        catalogRepositoryProvider.overrideWithValue(ShowcaseCatalog()),
        authRepositoryProvider.overrideWithValue(FakeAuth()),
        keyValueStoreProvider.overrideWithValue(InMemoryKeyValueStore()),
        initialSessionProvider.overrideWithValue(_session),
        initialQuickSignInProvider.overrideWithValue(null),
        biometricAuthenticatorProvider.overrideWithValue(FakeBiometrics(available: false)),
        initialBiometricPreferenceProvider.overrideWithValue(BiometricPreference.declined),
      ],
      child: const MaqamApp(),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  late HttpServer server;

  setUpAll(() async {
    // The test binding answers every HTTP request with an error; the images
    // come from a real local server instead.
    HttpOverrides.global = null;
    server = await _imageServer();
    imageHost = 'http://127.0.0.1:${server.port}';
    await _loadFonts();
  });

  tearDownAll(() => server.close(force: true));

  final only = Platform.environment['SCENES']?.split(',');
  final devices = Platform.environment['DEVICES']?.split(',');

  for (final device in storeDevices) {
    if (devices != null && !devices.any(device.folder.startsWith)) continue;
    for (final scene in _scenes) {
      if (only != null && !only.any(scene.file.startsWith)) continue;
      testWidgets('${device.folder} ${scene.file}', (tester) async {
        debugDisableShadows = false;
        addTearDown(tester.view.reset);
        try {
          _setView(tester, device.rawPixels, device.pixelRatio, top: device.safeTop, bottom: device.safeBottom);
          await _pumpShowcaseApp(tester);
          await _settleImages(tester);
          await scene.open(tester);
          await _settleImages(tester);
          final raw = await _capture(tester);
          File('$_outDir/raw/${device.folder}/${scene.file}.png')
            ..createSync(recursive: true)
            ..writeAsBytesSync(raw);

          _setView(tester, device.canvas, device.canvas.width / (device.isTablet ? 820 : 402));
          await tester.pumpWidget(
            StoreMockup(
              device: device,
              title: scene.title,
              subtitle: scene.subtitle,
              screenshot: raw,
              darkStatusBar: scene.darkTop,
            ),
          );
          await _settleImages(tester);
          File('$_outDir/${device.folder}/${scene.file}.png')
            ..createSync(recursive: true)
            ..writeAsBytesSync(await _capture(tester));
          // Let timers the app started (image retries, polling) run out.
          await tester.pumpWidget(const SizedBox.shrink());
          await tester.pump(const Duration(minutes: 5));
        } finally {
          debugDisableShadows = true;
        }
      }, variant: TargetPlatformVariant.only(TargetPlatform.iOS));
    }
  }
}
