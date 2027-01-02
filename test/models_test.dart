import 'package:flutter_test/flutter_test.dart';
import 'package:m21_sales_app/data/models/order_model.dart';
import 'package:m21_sales_app/data/models/order_return_model.dart';
import 'package:m21_sales_app/data/models/payment_model.dart';
import 'package:m21_sales_app/data/models/store_model.dart';
import 'package:m21_sales_app/data/models/store_product_history_model.dart';
import 'package:m21_sales_app/data/models/store_product_recommendation_model.dart';
import 'package:m21_sales_app/data/models/user_model.dart';

void main() {
  group('Model deserialization and overdue checks', () {
    test('OrderModel.fromJson parses Map<dynamic, dynamic> items and payment', () {
      final rawItem = <dynamic, dynamic>{
        'id': '10',
        'product_id': '2',
        'product_name': 'Teh Celup M21 Melati',
        'unit': 'box',
        'quantity': '3',
        'unit_price': '300000',
        'is_discount_requested': 1,
        'discount_percentage': '0',
        'discount_amount': '0',
        'subtotal': '900000',
      };

      final rawPayment = <dynamic, dynamic>{
        'id': '11',
        'order_id': '5',
        'payment_method': 'transfer',
        'payment_status': 'pending',
        'bank_account_destination': 'BRI 300601003045505',
      };

      final order = OrderModel.fromJson({
        'id': '5',
        'order_number': 'M21-20261126-TEST',
        'user_id': '2',
        'store_id': '6',
        'total_amount': '900000',
        'order_status': 'approved',
        'items': <dynamic>[rawItem],
        'payment': rawPayment,
      });

      expect(order.id, 5);
      expect(order.items, hasLength(1));
      expect(order.items.first.productName, 'Teh Celup M21 Melati');
      expect(order.items.first.isDiscountRequested, isTrue);
      expect(order.payment, isNotNull);
      expect(order.payment!.paymentMethod, 'transfer');
    });

    test('PaymentModel.isOverdue is false on due date itself and true after', () {
      final now = DateTime.now();
      final today = DateTime(now.year, now.month, now.day);
      final yesterday = today.subtract(const Duration(days: 1));

      final dueToday = PaymentModel(
        id: 1,
        orderId: 1,
        paymentMethod: 'tempo',
        paymentStatus: 'pending',
        dueDate: today,
      );
      expect(dueToday.isOverdue, isFalse);

      final pastDue = PaymentModel(
        id: 2,
        orderId: 2,
        paymentMethod: 'tempo',
        paymentStatus: 'pending',
        dueDate: yesterday,
      );
      expect(pastDue.isOverdue, isTrue);
    });

    test('StoreModel and UserModel handle stringified IDs safely', () {
      final user = UserModel.fromJson({
        'id': '2',
        'username': 'sales1',
        'name': 'Budi',
        'role': 'sales',
        'status': 'active',
      });
      expect(user.id, 2);

      final store = StoreModel.fromJson(
        {
          'id': '6',
          'user_id': '2',
          'store_name': 'M22',
          'owner_name': 'Warto',
          'phone_number': '0808',
          'address': 'Sorogenen',
          'latitude': '-7.82',
          'longitude': '110.38',
        },
        currentUserId: 2,
      );
      expect(store.id, 6);
      expect(store.isMyStore, isTrue);
    });

    test('OrderModel netAmount & remainingAmount account for approved return deduction', () {
      final order = OrderModel.fromJson({
        'id': 12,
        'order_number': 'M21-20261228-RET01',
        'user_id': 2,
        'store_id': 1,
        'total_amount': 500000,
        'approved_return_amount': 200000,
        'approved_return_deduction': 200000,
        'net_amount': 300000,
        'pending_return_count': 1,
        'order_status': 'approved',
        'payment': {
          'id': 20,
          'order_id': 12,
          'payment_method': 'tempo',
          'payment_status': 'pending',
          'paid_amount': 100000,
          'remaining_amount': 200000,
        },
        'items': [
          {
            'id': 101,
            'product_id': 1,
            'product_name': 'Wafer M21',
            'unit': 'pack',
            'quantity': 5,
            'returned_quantity': 2,
            'returnable_quantity': 3,
            'unit_price': 100000,
            'subtotal': 500000,
          },
        ],
      });

      expect(order.hasReturnDeduction, isTrue);
      expect(order.netAmount, 300000);
      expect(order.paidAmount, 100000);
      expect(order.remainingAmount, 200000);
      expect(order.pendingReturnCount, 1);
      expect(order.items.first.returnedQuantity, 2);
      expect(order.items.first.returnableQuantity, 3);
      expect(order.items.first.netUnitPrice, 100000);
    });

    test('OrderModel poValue matches Web Admin financial return deduction formula', () {
      final order = OrderModel.fromJson({
        'id': 44,
        'order_number': 'M21-PO-SYNC',
        'user_id': 2,
        'store_id': 1,
        'total_amount': 500000,
        'approved_return_deduction': 0,
        'approved_financial_return_total': 150000,
        'po_value': 350000,
        'net_amount': 500000,
        'order_status': 'approved',
        'created_at': '2027-01-02T10:00:00Z',
        'items': [],
      });

      expect(order.netAmount, 500000);
      expect(order.poValue, 350000);
    });

    test('OrderReturnModel deserializes return header and items cleanly', () {
      final ret = OrderReturnModel.fromJson({
        'id': 5,
        'return_number': 'RET-20261228-ABC12',
        'order_id': 12,
        'order_number': 'M21-20261228-RET01',
        'store_id': 1,
        'store_name': 'Toko Makmur',
        'user_id': 2,
        'submitted_by': 'Budi Sales',
        'return_type': 'delivery',
        'return_type_label': 'Retur Kiriman',
        'resolution': 'deduct_bill',
        'resolution_label': 'Potong Tagihan',
        'status': 'approved',
        'status_label': 'Disetujui',
        'total_return_amount': 200000,
        'reason': 'Kemasan bocor',
        'admin_note': 'Diterima gudang',
        'created_at': '2026-12-28T08:00:00Z',
        'items': [
          {
            'id': 1,
            'order_item_id': 101,
            'product_id': 1,
            'product_name': 'Wafer M21',
            'unit': 'pack',
            'quantity': 2,
            'unit_price': 100000,
            'item_condition': 'damaged',
            'condition_label': 'Rusak / Kemasan Bocor',
            'subtotal': 200000,
          },
        ],
      });

      expect(ret.isApproved, isTrue);
      expect(ret.isDelivery, isTrue);
      expect(ret.totalReturnAmount, 200000);
      expect(ret.items, hasLength(1));
      expect(ret.items.first.conditionLabel, 'Rusak / Kemasan Bocor');
    });

    test('StoreProductHistoryResult deserializes summary and products cleanly', () {
      final result = StoreProductHistoryResult.fromJson({
        'period': '30d',
        'summary': {
          'total_orders': 3,
          'unique_products': 2,
          'total_units': 11,
          'total_returned_units': 1,
          'total_spent': '2100000',
          'last_order_at': '2026-12-28T09:15:00Z',
        },
        'data': [
          {
            'product_id': '1',
            'product_name': 'Kopi M21 Signature Blend',
            'sku': 'KOP-M21',
            'unit': 'BOX',
            'is_active': true,
            'current_price': 520000,
            'order_count': 2,
            'total_quantity': 4,
            'returned_quantity': 1,
            'net_quantity': 3,
            'total_spent': 1560000,
            'last_quantity': 2,
            'last_unit_price': 520000,
            'last_order_id': 9,
            'last_order_number': 'M21-20261228-0009',
            'last_purchased_at': '2026-12-28T09:15:00Z',
          },
          {
            'product_id': 99,
            'product_name': 'Biskuit Lama',
            'unit': 'pack',
            'is_active': 0,
            'current_price': 90000,
            'order_count': 1,
            'total_quantity': 8,
            'returned_quantity': 0,
            'total_spent': 540000,
            'last_quantity': 8,
            'last_unit_price': 67500,
            'last_order_id': 4,
            'last_order_number': 'M21-20261201-0004',
            'last_purchased_at': '2026-12-01T08:00:00Z',
          },
        ],
      });

      expect(result.period, '30d');
      expect(result.summary.totalOrders, 3);
      expect(result.summary.totalUnits, 11);
      expect(result.summary.totalReturnedUnits, 1);
      expect(result.summary.totalSpent, 2100000);
      expect(result.products, hasLength(2));
      expect(result.products.first.unit, 'box');
      expect(result.products.first.unitLabel, 'BOX');
      expect(result.products.first.netQuantity, 3);
      expect(result.products.first.isActive, isTrue);
      expect(result.products.last.isActive, isFalse);
      expect(result.products.last.netQuantity, 8);
    });

    test('StoreProductRecommendationResult deserializes meta and scored recommendations cleanly', () {
      final result = StoreProductRecommendationResult.fromJson({
        'meta': {
          'mode': 'personalized',
          'mode_label': 'Berbasis Histori Toko & Pola Belanja',
          'signals_used': ['Siklus Restock', 'Cross-Sell Toko Lain'],
          'restock_count': 1,
          'new_offer_count': 1,
        },
        'data': [
          {
            'product_id': 1,
            'product_name': 'Kopi M21 Signature Blend',
            'sku': 'KOP-M21',
            'strategy': 'restock',
            'strategy_label': 'Restock Rutin',
            'score': 89,
            'priority': 'high',
            'priority_label': 'Prioritas Tinggi',
            'reason': 'Biasanya restock tiap ~14 hari · Terakhir beli 18 hari lalu',
            'suggested_unit': 'BOX',
            'suggested_quantity': 2,
            'current_price': '520000',
          },
          {
            'product_id': 2,
            'product_name': 'Teh Celup M21 Melati',
            'strategy': 'cross_sell',
            'strategy_label': 'Tawaran Baru',
            'score': 78,
            'priority': 'medium',
            'priority_label': 'Direkomendasikan',
            'reason': 'Sering dibeli bersamaan dengan Kopi M21 di 3 toko lain',
            'suggested_unit': 'pack',
            'suggested_quantity': 1,
            'current_price': 80000,
          },
        ],
      });

      expect(result.meta.mode, 'personalized');
      expect(result.meta.signalsUsed, hasLength(2));
      expect(result.recommendations, hasLength(2));
      expect(result.recommendations.first.isRestock, isTrue);
      expect(result.recommendations.first.isHighPriority, isTrue);
      expect(result.recommendations.first.suggestedUnitLabel, 'BOX');
      expect(result.recommendations.first.score, 89);
      expect(result.recommendations.last.strategy, 'cross_sell');
      expect(result.recommendations.last.currentPrice, 80000);
    });

    test('StoreModel & ScheduleMeta handle schedule fields and nullable GPS cleanly', () {
      final meta = ScheduleMeta.fromJson({
        'date': '2026-12-29',
        'day_label': 'Selasa',
        'week_of_month': 5,
        'cycle': '13',
        'schedule_code': 'SELASA 13',
        'is_sunday': false,
      });
      expect(meta.scheduleCode, 'SELASA 13');
      expect(meta.weekOfMonth, 5);
      expect(meta.isSunday, isFalse);

      final store = StoreModel.fromJson({
        'id': 10,
        'user_id': 3,
        'store_code': 'JOG-000747',
        'store_name': 'PUSPO TOKO',
        'owner_name': 'PUSPO TOKO',
        'phone_number': null,
        'address': 'Baciro, Gondokusuman',
        'district': 'GONDOKUSUMAN',
        'latitude': null,
        'longitude': null,
        'has_coordinates': false,
        'visit_schedule': 'selasa 13',
        'is_scheduled_today': true,
      });
      expect(store.storeCode, 'JOG-000747');
      expect(store.district, 'GONDOKUSUMAN');
      expect(store.phoneNumber, '');
      expect(store.hasCoordinates, isFalse);
      expect(store.visitSchedule, 'SELASA 13');
      expect(store.isScheduledToday, isTrue);
    });
  });
}
