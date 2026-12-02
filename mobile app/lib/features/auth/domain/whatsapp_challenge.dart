/// Where a verification code goes, as chosen in the MAQAM dashboard.
enum OtpChannel {
  /// The customer sends us a short code on WhatsApp first, then gets the OTP in reply.
  whatsapp,

  /// The OTP is texted straight to the number.
  sms;

  static OtpChannel fromJson(Object? value) => value == 'sms' ? sms : whatsapp;
}

/// A started phone verification. Over WhatsApp it holds the code the customer
/// must send to MAQAM's number; over SMS the sign-in code is already on its way
/// and [otpValidFor] is set.
class WhatsappChallenge {
  const WhatsappChallenge({
    required this.id,
    required this.validFor,
    this.channel = OtpChannel.whatsapp,
    this.code,
    this.whatsappUrl,
    this.pollInterval = const Duration(seconds: 4),
    this.otpValidFor,
  });

  final String id;
  final OtpChannel channel;

  /// WhatsApp only: the text to send.
  final String? code;

  /// WhatsApp only: opens WhatsApp with the code already typed.
  final Uri? whatsappUrl;
  final Duration validFor;
  final Duration pollInterval;

  /// Set when the sign-in code was sent right away (SMS): no waiting step.
  final Duration? otpValidFor;
}

/// What the flow is for: a normal sign-in, replacing a forgotten password
/// (which signs in the same way, then asks for a new password), or moving a
/// signed-in account to a new number (proved from that number).
enum SignInPurpose { signIn, resetPassword, changePhone }

/// Handed to the code-entry step once the server has sent the sign-in code.
class OtpTicket {
  const OtpTicket({
    required this.challengeId,
    required this.validFor,
    this.purpose = SignInPurpose.signIn,
    this.channel = OtpChannel.whatsapp,
  });

  final String challengeId;
  final Duration validFor;
  final SignInPurpose purpose;

  /// How the code reached the customer, for the wording on the code screen.
  final OtpChannel channel;
}
