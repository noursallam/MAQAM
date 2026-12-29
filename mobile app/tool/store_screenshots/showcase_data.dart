// Fakes filled with believable data for the store screenshots. They extend the
// test fakes so every repository method the screens call still has an answer.
import 'package:maqam_app/features/catalog/domain/category.dart';
import 'package:maqam_app/features/catalog/domain/product.dart';
import 'package:maqam_app/features/catalog/domain/product_details.dart';
import 'package:maqam_app/features/catalog/domain/promo_banner.dart';
import 'package:maqam_app/features/loyalty/domain/wallet.dart';
import 'package:maqam_app/features/notifications/domain/app_notification.dart';
import 'package:maqam_app/features/orders/domain/order.dart';
import 'package:maqam_app/features/scan/domain/scan.dart';

import '../../test/support/test_app.dart';

/// Base URL of the local server that serves `tool/store_screenshots/images`.
String imageHost = 'http://127.0.0.1:0';

String img(String name) => '$imageHost/$name';

final _today = DateTime(2026, 12, 10, 11, 20);

List<Product> showcaseProducts() => [
  Product(
    id: 1,
    name: 'مفتاح مجوز أسود بإطار ذهبي',
    price: 68,
    imageUrl: img('switch_black.jpg'),
    categoryId: 1,
    categoryName: 'مفاتيح وبرايز',
  ),
  Product(
    id: 2,
    name: 'بريزة مجوفة شامبين',
    price: 90,
    imageUrl: img('socket_gold.jpg'),
    categoryId: 1,
    categoryName: 'مفاتيح وبرايز',
  ),
  Product(
    id: 3,
    name: 'قاطع ثنائي 32 أمبير 6 كيلو أمبير',
    price: 240,
    imageUrl: img('breakers.jpg'),
    categoryId: 2,
    categoryName: 'قواطع ولوحات توزيع',
  ),
  Product(
    id: 4,
    name: 'لفة سلك نحاس معزول 2.5 مم² 100 متر',
    price: 450,
    imageUrl: img('cables.jpg'),
    categoryId: 3,
    categoryName: 'كابلات وأسلاك',
  ),
  Product(
    id: 5,
    name: 'مفتاح تكييف 45 أمبير شامبين',
    price: 190,
    imageUrl: img('switch_gold.jpg'),
    categoryId: 1,
    categoryName: 'مفاتيح وبرايز',
  ),
  Product(
    id: 6,
    name: 'مفتاح ديفاتير رصاصي',
    price: 58,
    imageUrl: img('switch_grey.jpg'),
    categoryId: 1,
    categoryName: 'مفاتيح وبرايز',
  ),
  Product(
    id: 7,
    name: 'مفتاح لمس ذكي بشاشة',
    price: 1250,
    imageUrl: img('touch_panel.jpg'),
    categoryId: 1,
    categoryName: 'مفاتيح وبرايز',
  ),
  Product(
    id: 8,
    name: 'قاطع ثلاثي 63 أمبير',
    price: 780,
    imageUrl: img('breakers_small.jpg'),
    categoryId: 2,
    categoryName: 'قواطع ولوحات توزيع',
  ),
];

class ShowcaseCatalog extends FakeCatalog {
  @override
  Future<List<Category>> categories() async => const [
    Category(id: 1, name: 'مفاتيح وبرايز'),
    Category(id: 2, name: 'قواطع ولوحات توزيع'),
    Category(id: 3, name: 'كابلات وأسلاك'),
    Category(id: 4, name: 'إضاءة وليد'),
    Category(id: 5, name: 'أدوات وإكسسوارات'),
  ];

  @override
  Future<List<PromoBanner>> banners() async => [
    PromoBanner(id: 1, title: 'تشكيلة مقام الجديدة', imageUrl: img('banner.jpg')),
  ];

  @override
  Future<ProductPage> products({
    int? categoryId,
    String search = '',
    ProductSort sort = ProductSort.newest,
    int perPage = 30,
  }) async => ProductPage(items: showcaseProducts(), total: 113);

  @override
  Future<ProductDetails> product(int id) async => ProductDetails(
    product: showcaseProducts().firstWhere((p) => p.id == id, orElse: () => showcaseProducts().first),
    sku: 'MQM-SW-1G-BK',
    description: 'مفتاح إضاءة مجوز بلمسة ناعمة، إطار معدني ذهبي ووجه أسود مطفي، يُركّب في العلبة القياسية.',
    weight: '0.12',
    dimensions: '86 x 86 mm',
    colors: const [
      ProductColor(name: 'أسود', hex: '#1A1A1A'),
      ProductColor(name: 'رمادي', hex: '#8A8D93'),
      ProductColor(name: 'أبيض', hex: '#FFFFFF'),
    ],
    options: const [
      ProductOption(id: 11, name: 'الإطار', value: 'ذهبي', price: 68),
      ProductOption(id: 12, name: 'الإطار', value: 'فضي', price: 64),
    ],
  );
}

class ShowcaseLoyalty extends FakeLoyalty {
  @override
  Future<List<Reward>> rewards(RewardStatus status) async {
    final list = await super.rewards(status);
    return [
      for (final r in list)
        r.kind == RewardKind.product
            ? Reward(
                id: r.id,
                code: r.code,
                kind: r.kind,
                fromWheel: r.fromWheel,
                productName: 'بريزة مجوفة شامبين',
                productImageUrl: img('socket_gold.jpg'),
              )
            : r,
    ];
  }

  @override
  Future<Wallet> wallet() async => Wallet(
    balance: 3821,
    totalEarned: 4650,
    progress: 0.76,
    pointsToNextRank: 1179,
    rankName: 'ذهبي',
    rankIconUrl: img('rank_gold.png'),
    nextRankName: 'بلاتيني',
    nextRankMinPoints: 5000,
  );

  @override
  Future<List<PointsTransaction>> transactions({TransactionFilter filter = TransactionFilter.all}) async => [
    PointsTransaction(id: 1, points: 25, description: 'مسح كود مفتاح مجوز', date: _today),
    PointsTransaction(
      id: 2,
      points: 40,
      description: 'مسح كود قاطع ثنائي',
      date: _today.subtract(const Duration(days: 1)),
    ),
    PointsTransaction(
      id: 3,
      points: 100,
      description: 'جائزة عجلة الحظ',
      date: _today.subtract(const Duration(days: 2)),
    ),
    PointsTransaction(
      id: 4,
      points: -50,
      description: 'تكلفة عجلة الحظ',
      date: _today.subtract(const Duration(days: 2)),
    ),
    PointsTransaction(
      id: 5,
      points: 25,
      description: 'مسح كود بريزة مجوفة',
      date: _today.subtract(const Duration(days: 4)),
    ),
    PointsTransaction(
      id: 6,
      points: 60,
      description: 'مسح كود لفة سلك نحاس',
      date: _today.subtract(const Duration(days: 6)),
    ),
  ];

  @override
  Future<WheelConfig> wheel() async {
    final config = await super.wheel();
    return WheelConfig(enabled: true, cost: 50, balance: 3821, canSpin: true, slices: config.slices);
  }

  @override
  Future<List<LeaderboardEntry>> leaderboard() async => const [
    LeaderboardEntry(rank: 1, name: 'محمود حسن', points: 12450),
    LeaderboardEntry(rank: 2, name: 'كريم عادل', points: 10980),
    LeaderboardEntry(rank: 3, name: 'مصطفى سعيد', points: 9720),
    LeaderboardEntry(rank: 4, name: 'أحمد علي', points: 8135),
    LeaderboardEntry(rank: 5, name: 'يوسف إبراهيم', points: 7610),
    LeaderboardEntry(rank: 6, name: 'عمرو خالد', points: 6905),
    LeaderboardEntry(rank: 7, name: 'إسلام فتحي', points: 6240),
  ];
}

class ShowcaseScan extends FakeScan {
  @override
  Future<ScanResult> scan({required String serialCode, String? merchantCode}) async => const ScanResult(
    pointsAwarded: 25,
    newBalance: 3846,
    merchantName: 'معرض النور للأدوات الكهربائية',
    merchantPoints: 5,
  );

  @override
  Future<List<RecentMerchant>> recentMerchants() async => const [
    RecentMerchant(code: 'M-NOUR', name: 'معرض النور للأدوات الكهربائية'),
  ];
}

class ShowcaseOrders extends FakeOrders {
  final _shipped = Order(
    number: 'MQ-20261208-4417',
    status: OrderStatus.shipped,
    total: 1101,
    paymentMethod: 'cod',
    placedAt: DateTime(2026, 12, 8, 14, 5),
  );

  @override
  Future<List<Order>> orders() async => [
    _shipped,
    Order(
      number: 'MQ-20261121-3902',
      status: OrderStatus.delivered,
      total: 450,
      paymentMethod: 'kashier',
      placedAt: DateTime(2026, 11, 21),
    ),
    Order(
      number: 'MQ-20261030-3311',
      status: OrderStatus.delivered,
      total: 298,
      paymentMethod: 'cod',
      placedAt: DateTime(2026, 10, 30),
    ),
  ];

  @override
  Future<OrderDetails> order(String number) async => OrderDetails(
    order: _shipped,
    subtotal: 1066,
    shipping: 35,
    recipientName: 'أحمد علي',
    recipientPhone: '01012345678',
    addressLine: 'القاهرة، مدينة نصر، شارع مكرم عبيد',
    items: [
      OrderItem(name: 'قاطع ثنائي 32 أمبير 6 كيلو أمبير', quantity: 2, lineTotal: 480, imageUrl: img('breakers.jpg')),
      OrderItem(
        name: 'مفتاح مجوز أسود بإطار ذهبي',
        quantity: 2,
        lineTotal: 136,
        imageUrl: img('switch_black.jpg'),
        optionLabel: 'أسود',
      ),
      OrderItem(name: 'لفة سلك نحاس معزول 2.5 مم² 100 متر', quantity: 1, lineTotal: 450, imageUrl: img('cables.jpg')),
    ],
  );
}

class ShowcaseNotifications extends FakeNotifications {
  @override
  Future<NotificationFeed> feed() async => NotificationFeed(
    unreadCount: 2,
    items: [
      AppNotification(
        id: 1,
        title: 'طلبك في الطريق',
        body: 'تم شحن الطلب MQ-20261208-4417.',
        isRead: false,
        createdAt: _today,
      ),
      AppNotification(
        id: 2,
        title: 'مبروك! رتبة جديدة',
        body: 'تمت ترقيتك إلى رتبة ذهبي.',
        isRead: false,
        createdAt: _today.subtract(const Duration(days: 3)),
      ),
    ],
  );
}
