import SwiftUI
import UIKit

enum Motion {
    /// Системное «Уменьшение движения»: вместо пружин и back-кривых — короткое
    /// плавное проявление (fade) без перелётов.
    static var reduced: Bool { UIAccessibility.isReduceMotionEnabled }
    private static let fade = Animation.easeInOut(duration: 0.2)

    /// Figma EASE_IN_AND_OUT_BACK — cubic-bezier(0.7, -0.4, 0.4, 1.4).
    static func back(_ duration: Double = 0.8) -> Animation {
        reduced ? fade : .timingCurve(0.7, -0.4, 0.4, 1.4, duration: duration)
    }

    static var standard: Animation { back() }

    /// Лента чата (как в Telegram): новое сообщение и сдвиг соседей — быстрая пружина
    /// без выброса назад; у back-кривой первые ~200 мс почти нет движения.
    static var chatInsert: Animation { reduced ? fade : .spring(response: 0.32, dampingFraction: 0.86) }

    static var slow: Animation { reduced ? fade : .interpolatingSpring(mass: 1, stiffness: 80, damping: 20) }

    static let authField = Animation.timingCurve(0, 0, 0.58, 1, duration: 0.3)

    static let calendar = Animation.easeInOut(duration: 0.1)

    /// Figma EASE_IN_AND_OUT (0.42, 0, 0.58, 1).
    static func inOut(_ duration: Double) -> Animation {
        .timingCurve(0.42, 0, 0.58, 1, duration: duration)
    }
}
