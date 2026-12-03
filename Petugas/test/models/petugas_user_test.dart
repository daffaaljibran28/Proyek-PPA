import 'package:flutter_test/flutter_test.dart';
import 'package:sapa_petugas/models/petugas_user.dart';

Map<String, dynamic> _userJson({
  Object? noIdCard,
  bool includeNoIdCard = true,
}) {
  final json = <String, dynamic>{
    'id': 42,
    'name': 'Petugas Uji',
    'email': 'petugas@example.test',
    'role': 'petugas',
    'token': 'test-token',
  };
  if (includeNoIdCard) json['no_id_card'] = noIdCard;
  return json;
}

void main() {
  group('PetugasUser.fromJson', () {
    test('parses a populated no_id_card', () {
      final user = PetugasUser.fromJson(
        _userJson(noIdCard: 'CARD-42'),
      );

      expect(user.noIdCard, 'CARD-42');
    });

    test('accepts a null or missing no_id_card', () {
      final userWithNullCard = PetugasUser.fromJson(_userJson());
      final userWithoutCardField = PetugasUser.fromJson(
        _userJson(includeNoIdCard: false),
      );

      expect(userWithNullCard.noIdCard, isNull);
      expect(userWithoutCardField.noIdCard, isNull);
    });
  });

  test('toJson preserves no_id_card', () {
    final user = PetugasUser.fromJson(_userJson(noIdCard: 'CARD-42'));

    expect(user.toJson()['no_id_card'], 'CARD-42');
  });
}
