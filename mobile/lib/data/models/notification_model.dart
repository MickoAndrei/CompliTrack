import 'model_json.dart';

class NotificationModel {
  final String id;
  final String? recipientUserId;
  final String? senderUserId;
  final String type;
  final String title;
  final String message;
  final String? relatedCheckId;
  final String? relatedUserCode;
  final String? destination;
  final String? auditPlanId;
  final Map<String, dynamic>? announcement;
  final bool isRead;
  final DateTime createdAt;

  const NotificationModel({
    required this.id,
    this.recipientUserId,
    this.senderUserId,
    required this.type,
    required this.title,
    required this.message,
    this.relatedCheckId,
    this.relatedUserCode,
    this.destination,
    this.auditPlanId,
    this.announcement,
    required this.isRead,
    required this.createdAt,
  });

  factory NotificationModel.fromJson(Map<String, dynamic> json) {
    return NotificationModel(
      id: ModelJson.requiredString(json, '_id', alias: 'id'),
      recipientUserId: ModelJson.optionalString(json, 'recipientUserId'),
      senderUserId: ModelJson.optionalString(json, 'senderUserId'),
      type: ModelJson.requiredString(json, 'type'),
      title: ModelJson.requiredString(json, 'title'),
      message: ModelJson.optionalString(json, 'message') ?? '',
      relatedCheckId: ModelJson.optionalString(json, 'relatedCheckId'),
      relatedUserCode: ModelJson.optionalString(json, 'relatedUserCode'),
      announcement: json['announcement'] is Map
          ? Map<String, dynamic>.from(json['announcement'])
          : null,
      destination: ModelJson.optionalString(json, 'destination'),
      auditPlanId: ModelJson.optionalString(json, 'auditPlanId'),
      isRead: ModelJson.requiredBool(json, 'isRead'),
      createdAt: ModelJson.requiredDateTime(json, 'createdAt'),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      '_id': id,
      'recipientUserId': recipientUserId,
      'senderUserId': senderUserId,
      'type': type,
      'title': title,
      'message': message,
      'relatedCheckId': relatedCheckId,
      'relatedUserCode': relatedUserCode,
      'destination': destination,
      if (auditPlanId != null) 'auditPlanId': auditPlanId,
      if (announcement != null) 'announcement': announcement,
      'isRead': isRead,
      'createdAt': createdAt.toIso8601String(),
    };
  }
}
