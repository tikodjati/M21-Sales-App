class UserModel {
  final int id;
  final String username;
  final String name;
  final String role; // 'admin' or 'sales'
  final String status; // 'active' or 'inactive'

  UserModel({
    required this.id,
    required this.username,
    required this.name,
    required this.role,
    required this.status,
  });

  bool get isAdmin => role.toLowerCase() == 'admin';
  bool get isSales => role.toLowerCase() == 'sales';

  factory UserModel.fromJson(Map<String, dynamic> json) {
    return UserModel(
      id: json['id'] is int ? json['id'] : (int.tryParse(json['id']?.toString() ?? '0') ?? 0),
      username: json['username']?.toString() ?? '',
      name: json['name']?.toString() ?? '',
      role: json['role']?.toString() ?? 'sales',
      status: json['status']?.toString() ?? 'active',
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'username': username,
      'name': name,
      'role': role,
      'status': status,
    };
  }
}
