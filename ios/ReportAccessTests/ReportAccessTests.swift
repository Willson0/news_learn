import SwiftUI
import XCTest
@testable import KartaLikvidnosti

final class ReportAccessTests: XCTestCase {
    @MainActor
    func testScreenshots() async throws {
        let selection = FiltersResult(instruments: ["gold", "platinum", "brent"], statuses: ["hot", "actual", "inactual"])
        try await capture(FiltersSheet(initial: selection, onApply: { _ in }, onClose: {}), name: "filters")
        try await capture(BlockedAccountView(leaving: false, logout: {}), name: "blocked")
    }

    @MainActor
    private func capture<V: View>(_ view: V, name: String) async throws {
        let scene = try XCTUnwrap(UIApplication.shared.connectedScenes.compactMap { $0 as? UIWindowScene }.first)
        let window = UIWindow(windowScene: scene)
        window.overrideUserInterfaceStyle = .dark
        window.rootViewController = UIHostingController(rootView: view)
        window.makeKeyAndVisible()
        defer { window.isHidden = true }
        try await Task.sleep(nanoseconds: 500_000_000)
        let attachment = XCTAttachment(screenshot: XCUIScreen.main.screenshot())
        attachment.name = name
        attachment.lifetime = .keepAlways
        add(attachment)
    }
}
