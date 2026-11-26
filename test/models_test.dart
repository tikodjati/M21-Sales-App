import 'package:flutter_test/flutter_test.dart';
import 'package:m21_sales_app/data/models/order_model.dart';
import 'package:m21_sales_app/data/models/payment_model.dart';
import 'package:m21_sales_app/data/models/store_model.dart';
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
  });
}
