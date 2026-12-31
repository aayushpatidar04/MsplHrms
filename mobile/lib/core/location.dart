import 'package:geolocator/geolocator.dart';

/// Location is read once, at the moment of a punch or site visit. The app never tracks in the background.
Future<({Position? position, String? problem})> currentPosition() async {
  if (!await Geolocator.isLocationServiceEnabled()) return (position: null, problem: 'Location is switched off on this phone.');
  var permission = await Geolocator.checkPermission();
  if (permission == LocationPermission.denied) permission = await Geolocator.requestPermission();
  if (permission == LocationPermission.denied) return (position: null, problem: 'Location permission was not given.');
  if (permission == LocationPermission.deniedForever) return (position: null, problem: 'Location is blocked for this app. You can allow it in the phone settings.');
  try {
    return (position: await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 12))), problem: null);
  } catch (_) {
    return (position: null, problem: 'Your location could not be found just now.');
  }
}
