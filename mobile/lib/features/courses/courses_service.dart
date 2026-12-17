import '../../core/network/api_client.dart';

/// Courses/LMS (Phase 9). Private lesson files use signed expiring
/// URLs; external embeds are not access-controlled (say so in UI).
class CoursesService {
  CoursesService(this._api);
  final ApiClient _api;
  Future<Map<String, dynamic>> categories() => _api.get('/courses/categories');
  Future<Map<String, dynamic>> courses({int page = 1}) =>
      _api.get('/courses', query: {'page': page});
  Future<Map<String, dynamic>> course(String slug) => _api.get('/courses/$slug');
  Future<Map<String, dynamic>> enroll(String slug) =>
      _api.post('/courses/$slug/enroll');
  Future<Map<String, dynamic>> myLearning() => _api.get('/courses/my-learning');
  Future<Map<String, dynamic>> lesson(int id) => _api.get('/courses/lessons/$id');
  Future<Map<String, dynamic>> progress(int lessonId,
          {bool completed = false, int positionSeconds = 0}) =>
      _api.post('/courses/lessons/$lessonId/progress', body: {
        'completed': completed,
        'position_seconds': positionSeconds,
      });
}
