import 'dart:ui' as ui;
import '../../core/constants/app_colors.dart';
import 'current_user_avatar.dart';
import 'dashboard_heading.dart';

import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../../data/repositories/auth_repository.dart';
import '../providers/auth_provider.dart';

class ProfilePictureDialog extends StatefulWidget {
  const ProfilePictureDialog({super.key});

  static Future<bool?> show(BuildContext context) {
    return showModalBottomSheet<bool>(
      useRootNavigator: true,
      useSafeArea: true,
      isScrollControlled: true,
      showDragHandle: true,
      backgroundColor: Colors.white,
      constraints: const BoxConstraints(maxWidth: 500),
      sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
          ? AnimationStyle.noAnimation
          : null,
      context: context,
      barrierColor: const Color(0x660F172A),
      builder: (_) => const ProfilePictureDialog(),
    );
  }

  @override
  State<ProfilePictureDialog> createState() => _ProfilePictureDialogState();
}

class _ProfilePictureDialogState extends State<ProfilePictureDialog> {
  bool _picking = false;
  static const _gold = Color(0xFFFFC72C);
  static const _maxFileSize = 2 * 1024 * 1024;
  final _authRepository = AuthRepository();
  Uint8List? _photoBytes;
  String? _fileName;
  String? _errorMessage;
  bool _isSaving = false;

  Future<void> _choosePhoto() async {
    if (_isSaving || _picking) return;
    setState(() {
      _errorMessage = null;
      _picking = true;
    });

    try {
      final file = await FilePicker.pickFile(
        type: FileType.custom,
        allowedExtensions: const ['jpg', 'jpeg', 'png', 'webp'],
      );
      if (file == null || !mounted) return;

      final extension = file.extension?.toLowerCase();
      if (!const {'jpg', 'jpeg', 'png', 'webp'}.contains(extension)) {
        setState(() => _errorMessage = 'Choose a JPG, PNG, or WebP image.');
        return;
      }

      final bytes = await file.readAsBytes();
      if (!mounted) return;
      if (bytes.isEmpty) {
        setState(() => _errorMessage = 'The selected photo is empty.');
        return;
      }
      if (bytes.length > _maxFileSize) {
        setState(() => _errorMessage = 'Choose an image up to 2 MB.');
        return;
      }
      final codec = await ui.instantiateImageCodec(bytes,
          targetWidth: 256, allowUpscaling: false);
      try {
        final frame = await codec.getNextFrame();
        frame.image.dispose();
      } finally {
        codec.dispose();
      }
      if (!mounted) return;
      setState(() {
        _photoBytes = bytes;
        _fileName = file.name;
      });
    } on PlatformException catch (error) {
      if (mounted) {
        setState(
            () => _errorMessage = error.message ?? 'Unable to choose a photo.');
      }
    } on Exception {
      if (mounted)
        setState(() => _errorMessage =
            'Unable to read this picture. Choose another image.');
    } finally {
      if (mounted) setState(() => _picking = false);
    }
  }

  Future<void> _savePhoto() async {
    final photoBytes = _photoBytes;
    final fileName = _fileName;
    if (photoBytes == null || fileName == null) {
      setState(() => _errorMessage = 'Choose a photo before saving.');
      return;
    }

    setState(() {
      _isSaving = true;
      _errorMessage = null;
    });
    try {
      await _authRepository.uploadAvatar(bytes: photoBytes, filename: fileName);
      if (!mounted) return;
      context.read<AuthProvider>().refreshAvatar();
      Navigator.of(context).pop(true);
    } on DioException catch (error) {
      if (mounted) {
        final response = error.response?.data;
        final message = response is Map && response['message'] is String
            ? response['message'] as String
            : 'Could not save your photo. Please try again.';
        setState(() => _errorMessage = message);
      }
    } on Exception catch (error) {
      if (mounted) {
        setState(() => _errorMessage = 'Could not save your photo: $error');
      }
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final photo = _photoBytes;
    final busy = _isSaving || _picking;
    final auth = context.watch<AuthProvider>();
    final reduced = MediaQuery.disableAnimationsOf(context);
    return PopScope(
        canPop: !busy,
        child: SafeArea(
            top: false,
            child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Row(children: [
                        const Expanded(
                            child:
                                DashboardHeading.workspace('Upload Picture')),
                        IconButton(
                            tooltip: 'Close',
                            onPressed: busy
                                ? null
                                : () => Navigator.pop(context, false),
                            icon: const Icon(Icons.close_rounded))
                      ]),
                      const SizedBox(height: 16),
                      Center(
                          child: Semantics(
                              label: photo == null
                                  ? 'Current profile picture'
                                  : 'New picture preview',
                              image: true,
                              child: AnimatedSwitcher(
                                  duration: reduced
                                      ? Duration.zero
                                      : const Duration(milliseconds: 180),
                                  child: photo == null
                                      ? CurrentUserAvatar(
                                          key: ValueKey(auth.currentUser?.id),
                                          radius: 62,
                                          avatarVersion: auth.avatarVersion)
                                      : Container(
                                          key: ObjectKey(photo),
                                          height: 128,
                                          width: 128,
                                          padding: const EdgeInsets.all(2),
                                          decoration: const BoxDecoration(
                                              shape: BoxShape.circle,
                                              color: _gold),
                                          child: ClipOval(
                                              child: Image.memory(photo,
                                                  fit: BoxFit.cover)))))),
                      const SizedBox(height: 16),
                      if (photo != null)
                        Padding(
                            padding: const EdgeInsets.only(bottom: 6),
                            child: Text(_fileName!,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                textAlign: TextAlign.center,
                                style: Theme.of(context).textTheme.titleSmall)),
                      Text('JPG, PNG or WebP · Up to 2 MB',
                          textAlign: TextAlign.center,
                          style: Theme.of(context)
                              .textTheme
                              .bodyMedium
                              ?.copyWith(color: const Color(0xff516480))),
                      if (_errorMessage != null)
                        Padding(
                            padding: const EdgeInsets.only(top: 12),
                            child: Semantics(
                                liveRegion: true,
                                child: Text(_errorMessage!,
                                    textAlign: TextAlign.center,
                                    style: const TextStyle(
                                        color: AppColors.error)))),
                      const SizedBox(height: 22),
                      if (photo != null) ...[
                        OutlinedButton.icon(
                            onPressed: busy ? null : _choosePhoto,
                            style: OutlinedButton.styleFrom(
                                minimumSize: const Size.fromHeight(48),
                                foregroundColor: AppColors.ustpNavy),
                            icon: const Icon(Icons.photo_library_outlined,
                                size: 20),
                            label: const Text('Choose another picture')),
                        const SizedBox(height: 10)
                      ],
                      FilledButton.icon(
                          style: FilledButton.styleFrom(
                              minimumSize: const Size.fromHeight(50),
                              backgroundColor: AppColors.ustpNavy),
                          onPressed: busy
                              ? null
                              : photo == null
                                  ? _choosePhoto
                                  : _savePhoto,
                          icon: busy
                              ? const SizedBox.square(
                                  dimension: 18,
                                  child:
                                      CircularProgressIndicator(strokeWidth: 2))
                              : Icon(
                                  photo == null
                                      ? Icons.photo_library_outlined
                                      : Icons.check_rounded,
                                  size: 20),
                          label: Text(_isSaving
                              ? 'Saving…'
                              : _picking
                                  ? 'Opening…'
                                  : photo == null
                                      ? 'Choose Picture'
                                      : 'Save Picture'))
                    ]))));
  }
}
