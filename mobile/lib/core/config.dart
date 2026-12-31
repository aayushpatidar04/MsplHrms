/// Set per environment at build time: --dart-define=API_URL=https://hrms.example.com
class Config {
  static const baseUrl = String.fromEnvironment('API_URL', defaultValue: 'http://10.0.2.2:8000');
  static String get api => '$baseUrl/api/v1';
}
