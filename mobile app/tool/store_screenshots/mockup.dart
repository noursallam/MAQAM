// The marketing canvas: brand background, headline and a device frame
// holding a raw screenshot of the app.
import 'dart:math' as math;
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:maqam_app/core/theme/app_colors.dart';

const _font = 'IBM Plex Sans Arabic';

/// A device the App Store asks screenshots for.
class StoreDevice {
  const StoreDevice({
    required this.folder,
    required this.canvas,
    required this.screen,
    required this.pixelRatio,
    required this.isTablet,
    required this.safeTop,
    required this.safeBottom,
    this.isAndroid = false,
  });

  final String folder;

  /// Final image size in pixels.
  final Size canvas;

  /// The app's logical screen size when the raw screenshot is taken.
  final Size screen;
  final double pixelRatio;
  final bool isTablet;
  final double safeTop;
  final double safeBottom;

  /// Google Play rejects phone screenshots longer than 2:1, and an Android
  /// listing should not show an iPhone: a punch-hole camera replaces the island.
  final bool isAndroid;

  Size get rawPixels => screen * pixelRatio;
}

const storeDevices = [
  StoreDevice(
    folder: 'iphone_6.9_1320x2868',
    canvas: Size(1320, 2868),
    screen: Size(440, 956),
    pixelRatio: 3,
    isTablet: false,
    safeTop: 62,
    safeBottom: 34,
  ),
  StoreDevice(
    folder: 'iphone_6.3_1206x2622',
    canvas: Size(1206, 2622),
    screen: Size(402, 874),
    pixelRatio: 3,
    isTablet: false,
    safeTop: 62,
    safeBottom: 34,
  ),
  StoreDevice(
    folder: 'ipad_13_2064x2752',
    canvas: Size(2064, 2752),
    screen: Size(1032, 1376),
    pixelRatio: 2,
    isTablet: true,
    safeTop: 24,
    safeBottom: 20,
  ),
  StoreDevice(
    folder: 'android_phone_1080x2160',
    canvas: Size(1080, 2160),
    screen: Size(412, 892),
    pixelRatio: 2.625,
    isTablet: false,
    safeTop: 48,
    safeBottom: 24,
    isAndroid: true,
  ),
];

class StoreMockup extends StatelessWidget {
  const StoreMockup({
    super.key,
    required this.device,
    required this.title,
    required this.subtitle,
    required this.screenshot,
    this.darkStatusBar = false,
  });

  final StoreDevice device;
  final String title;
  final String subtitle;
  final Uint8List screenshot;

  /// White status-bar glyphs, for screens with a dark top.
  final bool darkStatusBar;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, box) {
        final w = box.maxWidth;
        final h = box.maxHeight;
        // Scale fonts to the canvas so every size reads the same.
        final unit = device.isTablet ? w / 820 : w / 402;
        final textTop = h * (device.isTablet ? 0.045 : 0.055);
        final phoneTop = h * (device.isTablet ? 0.155 : 0.15);
        final bottomGap = h * (device.isTablet ? 0.0 : 0.045);
        final bezel = device.isTablet ? 0.028 : 0.045; // of the device width
        final screenAspect = device.screen.height / device.screen.width;

        var deviceWidth = w * (device.isTablet ? 0.84 : 0.84);
        double deviceHeight(double dw) => dw * (1 - 2 * bezel) * screenAspect + 2 * dw * bezel;
        final room = h - phoneTop - bottomGap;
        if (deviceHeight(deviceWidth) > room && !device.isTablet) {
          deviceWidth = deviceWidth * room / deviceHeight(deviceWidth);
        }

        return Directionality(
          textDirection: TextDirection.rtl,
          child: Stack(
            clipBehavior: Clip.hardEdge,
            children: [
              const Positioned.fill(child: _Backdrop()),
              Positioned(
                top: textTop,
                left: w * 0.06,
                right: w * 0.06,
                child: Column(
                  children: [
                    FittedBox(
                      fit: BoxFit.scaleDown,
                      child: Text(
                        title,
                        textAlign: TextAlign.center,
                        maxLines: 1,
                        style: TextStyle(
                          fontFamily: _font,
                          fontWeight: FontWeight.w700,
                          fontSize: 31 * unit,
                          height: 1.25,
                          color: Colors.white,
                        ),
                      ),
                    ),
                    SizedBox(height: 8 * unit),
                    FittedBox(
                      fit: BoxFit.scaleDown,
                      child: Text(
                        subtitle,
                        textAlign: TextAlign.center,
                        maxLines: 1,
                        style: TextStyle(
                          fontFamily: _font,
                          fontWeight: FontWeight.w500,
                          fontSize: 16 * unit,
                          height: 1.3,
                          color: AppColors.goldBright,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              Positioned(
                top: phoneTop,
                left: (w - deviceWidth) / 2,
                width: deviceWidth,
                height: deviceHeight(deviceWidth),
                child: _DeviceFrame(
                  device: device,
                  bezelFraction: bezel,
                  screenshot: screenshot,
                  darkStatusBar: darkStatusBar,
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}

class _Backdrop extends StatelessWidget {
  const _Backdrop();

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [Color(0xFF232A3E), AppColors.navy, AppColors.navyDeep],
          stops: [0, 0.45, 1],
        ),
      ),
      child: Stack(
        children: [
          // A soft gold glow behind the device.
          Positioned.fill(
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: RadialGradient(
                  center: const Alignment(0, -0.15),
                  radius: 0.75,
                  colors: [AppColors.gold.withValues(alpha: 0.22), AppColors.gold.withValues(alpha: 0)],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _DeviceFrame extends StatelessWidget {
  const _DeviceFrame({
    required this.device,
    required this.bezelFraction,
    required this.screenshot,
    required this.darkStatusBar,
  });

  final StoreDevice device;
  final double bezelFraction;
  final Uint8List screenshot;
  final bool darkStatusBar;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, box) {
        final w = box.maxWidth;
        final bezel = w * bezelFraction;
        final outerRadius = w * (device.isTablet ? 0.045 : 0.165);
        final screenRadius = outerRadius - bezel * 0.8;
        final rim = w * (device.isTablet ? 0.006 : 0.011);
        // Logical points of the app screen, mapped to this frame's size.
        final pt = (w - 2 * bezel) / device.screen.width;

        return Stack(
          clipBehavior: Clip.none,
          children: [
            if (!device.isTablet && !device.isAndroid) ..._sideButtons(w, box.maxHeight),
            // Titanium rim.
            Positioned.fill(
              child: DecoratedBox(
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(outerRadius),
                  gradient: const LinearGradient(
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                    colors: [Color(0xFF9DA0A6), Color(0xFF4A4C52), Color(0xFF8E9197), Color(0xFF3E4046)],
                    stops: [0, 0.35, 0.65, 1],
                  ),
                  boxShadow: [
                    BoxShadow(
                      color: Colors.black.withValues(alpha: 0.55),
                      blurRadius: w * 0.08,
                      offset: Offset(0, w * 0.03),
                    ),
                  ],
                ),
              ),
            ),
            // Black glass around the screen.
            Positioned.fill(
              child: Padding(
                padding: EdgeInsets.all(rim),
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    color: const Color(0xFF050505),
                    borderRadius: BorderRadius.circular(outerRadius - rim),
                  ),
                ),
              ),
            ),
            Positioned.fill(
              child: Padding(
                padding: EdgeInsets.all(bezel),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(screenRadius),
                  child: Stack(
                    children: [
                      Positioned.fill(
                        child: Image.memory(screenshot, fit: BoxFit.fill, filterQuality: FilterQuality.high),
                      ),
                      Positioned(
                        top: 0,
                        left: 0,
                        right: 0,
                        height: (device.isTablet ? device.safeTop : 54) * pt,
                        child: _StatusBar(pt: pt, dark: darkStatusBar, tablet: device.isTablet),
                      ),
                      if (device.isAndroid)
                        Positioned(
                          top: 14 * pt,
                          left: (device.screen.width / 2 - 6) * pt,
                          width: 12 * pt,
                          height: 12 * pt,
                          child: const DecoratedBox(
                            decoration: BoxDecoration(color: Colors.black, shape: BoxShape.circle),
                          ),
                        )
                      else if (!device.isTablet)
                        Positioned(
                          top: 11 * pt,
                          left: (device.screen.width / 2 - 63) * pt,
                          width: 126 * pt,
                          height: 37 * pt,
                          child: DecoratedBox(
                            decoration: BoxDecoration(
                              color: Colors.black,
                              borderRadius: BorderRadius.circular(19 * pt),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
            ),
            if (device.isTablet)
              Positioned(
                top: bezel / 2 - w * 0.004,
                left: w / 2 - w * 0.004,
                width: w * 0.008,
                height: w * 0.008,
                child: const DecoratedBox(
                  decoration: BoxDecoration(color: Color(0xFF1A1D24), shape: BoxShape.circle),
                ),
              ),
          ],
        );
      },
    );
  }

  List<Widget> _sideButtons(double w, double h) {
    const color = Color(0xFF55585E);
    final t = w * 0.012;
    Widget button({required bool left, required double top, required double length}) => Positioned(
      top: h * top,
      left: left ? -t * 0.8 : null,
      right: left ? null : -t * 0.8,
      width: t * 1.6,
      height: h * length,
      child: DecoratedBox(
        decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(t)),
      ),
    );
    return [
      button(left: true, top: 0.16, length: 0.035),
      button(left: true, top: 0.225, length: 0.065),
      button(left: true, top: 0.305, length: 0.065),
      button(left: false, top: 0.25, length: 0.1),
    ];
  }
}

/// iOS status bar: time on one side, signal, Wi-Fi and battery on the other.
class _StatusBar extends StatelessWidget {
  const _StatusBar({required this.pt, required this.dark, required this.tablet});

  final double pt;
  final bool dark;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final color = dark ? Colors.white : Colors.black;
    return Directionality(
      textDirection: TextDirection.ltr,
      child: Padding(
        padding: EdgeInsets.only(
          left: (tablet ? 22 : 50) * pt,
          right: (tablet ? 22 : 34) * pt,
          top: (tablet ? 2 : 6) * pt,
        ),
        child: Row(
          children: [
            Text(
              '9:41',
              style: TextStyle(
                fontFamily: 'IBM Plex Sans Arabic',
                fontWeight: FontWeight.w600,
                fontSize: (tablet ? 14 : 17) * pt,
                color: color,
                height: 1,
              ),
            ),
            const Spacer(),
            CustomPaint(size: Size(18 * pt, 12 * pt), painter: _SignalPainter(color)),
            SizedBox(width: 6 * pt),
            CustomPaint(size: Size(17 * pt, 12 * pt), painter: _WifiPainter(color)),
            SizedBox(width: 6 * pt),
            CustomPaint(size: Size(27 * pt, 13 * pt), painter: _BatteryPainter(color)),
          ],
        ),
      ),
    );
  }
}

class _SignalPainter extends CustomPainter {
  _SignalPainter(this.color);
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()..color = color;
    final barW = size.width / 5.2;
    for (var i = 0; i < 4; i++) {
      final barH = size.height * (0.35 + 0.65 * i / 3);
      final x = i * barW * 1.4;
      canvas.drawRRect(
        RRect.fromRectAndRadius(Rect.fromLTWH(x, size.height - barH, barW, barH), Radius.circular(barW * 0.3)),
        paint,
      );
    }
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class _WifiPainter extends CustomPainter {
  _WifiPainter(this.color);
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final center = Offset(size.width / 2, size.height * 0.98);
    final stroke = size.height * 0.17;
    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = stroke
      ..strokeCap = StrokeCap.round;
    for (final r in [size.height * 0.88, size.height * 0.56]) {
      canvas.drawArc(Rect.fromCircle(center: center, radius: r), -math.pi * 0.75, math.pi * 0.5, false, paint);
    }
    final dot = Path()
      ..moveTo(center.dx, center.dy)
      ..arcTo(Rect.fromCircle(center: center, radius: size.height * 0.3), -math.pi * 0.75, math.pi * 0.5, false)
      ..close();
    canvas.drawPath(dot, Paint()..color = color);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class _BatteryPainter extends CustomPainter {
  _BatteryPainter(this.color);
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final bodyW = size.width * 0.9;
    final body = RRect.fromRectAndRadius(Rect.fromLTWH(0, 0, bodyW, size.height), Radius.circular(size.height * 0.3));
    canvas.drawRRect(
      body,
      Paint()
        ..color = color.withValues(alpha: 0.4)
        ..style = PaintingStyle.stroke
        ..strokeWidth = size.height * 0.08,
    );
    final inset = size.height * 0.16;
    canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromLTWH(inset, inset, bodyW - 2 * inset, size.height - 2 * inset),
        Radius.circular(size.height * 0.18),
      ),
      Paint()..color = color,
    );
    canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromLTWH(bodyW + size.width * 0.03, size.height * 0.32, size.width * 0.06, size.height * 0.36),
        Radius.circular(size.height * 0.1),
      ),
      Paint()..color = color.withValues(alpha: 0.4),
    );
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

/// A QR-looking pattern for the camera mock: three finder squares and
/// deterministic modules. It encodes nothing.
class QrPatternPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    const n = 25;
    final m = size.width / n;
    final paint = Paint()..color = const Color(0xFF111111);
    bool inFinder(int x, int y) => (x < 8 && y < 8) || (x >= n - 8 && y < 8) || (x < 8 && y >= n - 8);
    var seed = 20261210;
    for (var y = 0; y < n; y++) {
      for (var x = 0; x < n; x++) {
        seed = (seed * 1103515245 + 12345) & 0x7fffffff;
        if (!inFinder(x, y) && seed % 100 < 48) {
          canvas.drawRect(Rect.fromLTWH(x * m, y * m, m + 0.3, m + 0.3), paint);
        }
      }
    }
    for (final origin in [Offset.zero, Offset((n - 7) * m, 0), Offset(0, (n - 7) * m)]) {
      canvas.drawRect(origin & Size(7 * m, 7 * m), paint);
      canvas.drawRect((origin + Offset(m, m)) & Size(5 * m, 5 * m), Paint()..color = Colors.white);
      canvas.drawRect((origin + Offset(2 * m, 2 * m)) & Size(3 * m, 3 * m), paint);
    }
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}
