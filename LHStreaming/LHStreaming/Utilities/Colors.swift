import SwiftUI

extension Color {
    static let lhRed = Color(red: 229/255, green: 9/255, blue: 20/255)
    static let lhBackground = Color(red: 20/255, green: 20/255, blue: 20/255)
    static let lhCardBackground = Color(red: 30/255, green: 30/255, blue: 30/255)
    static let lhGray = Color(red: 109/255, green: 109/255, blue: 110/255)
}

extension LinearGradient {
    static let lhHeroGradient = LinearGradient(
        colors: [
            Color.black.opacity(0.9),
            Color.black.opacity(0.4),
            Color.clear
        ],
        startPoint: .leading,
        endPoint: .trailing
    )
    
    static let lhBottomGradient = LinearGradient(
        colors: [
            Color.clear,
            Color.black.opacity(0.8),
            Color.black
        ],
        startPoint: .top,
        endPoint: .bottom
    )
}
