class User {
  User({
    required this.id,
    required this.name,
    required this.email,
    required this.role,
    this.misRole,
    this.misAdminId,
    this.isSuperadmin = false,
  });

  final int id;
  final String name;
  final String email;
  final String role;
  final String? misRole;
  final int? misAdminId;
  final bool isSuperadmin;

  factory User.fromJson(Map<String, dynamic> j) {
    return User(
      id: j['id'] as int,
      name: j['name'] as String,
      email: j['email'] as String,
      role: j['role'] as String,
      misRole: j['mis_role'] as String?,
      misAdminId: (j['mis_admin_id'] as num?)?.toInt(),
      isSuperadmin: j['is_superadmin'] == true,
    );
  }
}
