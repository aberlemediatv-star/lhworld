import SwiftUI
import AVKit

struct VideoPlayerView: View {
    let video: Video
    @Environment(\.dismiss) private var dismiss
    @StateObject private var playerManager = VideoPlayerManager()
    @State private var showControls = true
    @State private var controlsTimer: Timer?
    
    var body: some View {
        ZStack {
            Color.black.ignoresSafeArea()
            
            if let player = playerManager.player {
                VideoPlayer(player: player)
                    .ignoresSafeArea()
                    .onTapGesture {
                        toggleControls()
                    }
            } else {
                ProgressView()
                    .progressViewStyle(CircularProgressViewStyle(tint: .white))
                    .scaleEffect(1.5)
            }
            
            // Custom Controls Overlay
            if showControls {
                VStack {
                    // Top Bar
                    HStack {
                        Button(action: { dismiss() }) {
                            Image(systemName: "xmark")
                                .font(.title2)
                                .foregroundColor(.white)
                                .padding(12)
                                .background(Circle().fill(Color.black.opacity(0.5)))
                        }
                        
                        Spacer()
                        
                        Text(video.title)
                            .font(.headline)
                            .foregroundColor(.white)
                        
                        Spacer()
                        
                        // Placeholder for symmetry
                        Color.clear.frame(width: 44, height: 44)
                    }
                    .padding()
                    
                    Spacer()
                    
                    // Bottom Controls
                    VStack(spacing: 12) {
                        // Progress Bar
                        ProgressSlider(
                            value: $playerManager.currentTime,
                            total: playerManager.duration,
                            onEditingChanged: { editing in
                                if !editing {
                                    playerManager.seek(to: playerManager.currentTime)
                                }
                            }
                        )
                        
                        // Time Labels
                        HStack {
                            Text(formatTime(playerManager.currentTime))
                            Spacer()
                            Text(formatTime(playerManager.duration))
                        }
                        .font(.caption)
                        .foregroundColor(.white)
                        
                        // Playback Controls
                        HStack(spacing: 40) {
                            Button(action: { playerManager.skip(seconds: -10) }) {
                                Image(systemName: "gobackward.10")
                                    .font(.title)
                                    .foregroundColor(.white)
                            }
                            
                            Button(action: { playerManager.togglePlayPause() }) {
                                Image(systemName: playerManager.isPlaying ? "pause.fill" : "play.fill")
                                    .font(.largeTitle)
                                    .foregroundColor(.white)
                            }
                            
                            Button(action: { playerManager.skip(seconds: 10) }) {
                                Image(systemName: "goforward.10")
                                    .font(.title)
                                    .foregroundColor(.white)
                            }
                        }
                    }
                    .padding()
                    .background(
                        LinearGradient(
                            colors: [Color.clear, Color.black.opacity(0.8)],
                            startPoint: .top,
                            endPoint: .bottom
                        )
                    )
                }
            }
        }
        .onAppear {
            setupPlayer()
            startControlsTimer()
        }
        .onDisappear {
            saveProgress()
            playerManager.cleanup()
        }
        .statusBarHidden(true)
    }
    
    private func setupPlayer() {
        guard let source = video.primarySource else { return }
        
        let url: URL?
        switch source.type {
        case .hls, .mp4:
            url = URL(string: source.url)
        default:
            url = nil
        }
        
        if let url = url {
            playerManager.setupPlayer(with: url)
            playerManager.play()
        }
    }
    
    private func toggleControls() {
        withAnimation(.easeInOut(duration: 0.2)) {
            showControls.toggle()
        }
        if showControls {
            startControlsTimer()
        }
    }
    
    private func startControlsTimer() {
        controlsTimer?.invalidate()
        controlsTimer = Timer.scheduledTimer(withTimeInterval: 4, repeats: false) { _ in
            Task { @MainActor in
                if playerManager.isPlaying {
                    withAnimation {
                        showControls = false
                    }
                }
            }
        }
    }
    
    private func saveProgress() {
        guard playerManager.duration > 0 else { return }
        let progress = playerManager.currentTime / playerManager.duration
        Task {
            try? await APIClient.shared.updateWatchProgress(videoId: video.id, progress: progress)
        }
    }
    
    private func formatTime(_ seconds: Double) -> String {
        guard !seconds.isNaN && seconds.isFinite else { return "0:00" }
        let mins = Int(seconds) / 60
        let secs = Int(seconds) % 60
        return String(format: "%d:%02d", mins, secs)
    }
}

struct ProgressSlider: View {
    @Binding var value: Double
    let total: Double
    let onEditingChanged: (Bool) -> Void
    
    var body: some View {
        GeometryReader { geometry in
            ZStack(alignment: .leading) {
                // Background
                Rectangle()
                    .fill(Color.white.opacity(0.3))
                    .frame(height: 4)
                
                // Progress
                Rectangle()
                    .fill(Color.lhRed)
                    .frame(width: total > 0 ? CGFloat(value / total) * geometry.size.width : 0, height: 4)
            }
            .cornerRadius(2)
            .gesture(
                DragGesture(minimumDistance: 0)
                    .onChanged { gesture in
                        let newValue = Double(gesture.location.x / geometry.size.width) * total
                        value = max(0, min(total, newValue))
                        onEditingChanged(true)
                    }
                    .onEnded { _ in
                        onEditingChanged(false)
                    }
            )
        }
        .frame(height: 4)
    }
}

@MainActor
class VideoPlayerManager: ObservableObject {
    @Published var player: AVPlayer?
    @Published var isPlaying = false
    @Published var currentTime: Double = 0
    @Published var duration: Double = 0
    
    private var timeObserver: Any?
    
    func setupPlayer(with url: URL) {
        let playerItem = AVPlayerItem(url: url)
        player = AVPlayer(playerItem: playerItem)
        
        timeObserver = player?.addPeriodicTimeObserver(
            forInterval: CMTime(seconds: 0.5, preferredTimescale: 600),
            queue: .main
        ) { [weak self] time in
            Task { @MainActor in
                self?.currentTime = time.seconds
            }
        }
        
        // Observe duration
        Task {
            if let duration = try? await playerItem.asset.load(.duration) {
                self.duration = duration.seconds
            }
        }
    }
    
    func play() {
        player?.play()
        isPlaying = true
    }
    
    func pause() {
        player?.pause()
        isPlaying = false
    }
    
    func togglePlayPause() {
        if isPlaying {
            pause()
        } else {
            play()
        }
    }
    
    func seek(to seconds: Double) {
        let time = CMTime(seconds: seconds, preferredTimescale: 600)
        player?.seek(to: time)
    }
    
    func skip(seconds: Double) {
        let newTime = currentTime + seconds
        seek(to: max(0, min(duration, newTime)))
    }
    
    func cleanup() {
        if let observer = timeObserver {
            player?.removeTimeObserver(observer)
        }
        player?.pause()
        player = nil
    }
}

#Preview {
    VideoPlayerView(video: Video(
        id: 1,
        title: "Men O' War",
        slug: "men-o-war",
        description: "Test",
        thumbnail: nil,
        duration: 1200,
        year: 1929,
        genres: [],
        sources: [VideoSource(url: "https://example.com/video.m3u8", type: .hls, quality: "1080p", language: "en")],
        isFree: true,
        videoType: .short
    ))
}
