// Recorta el producto de cada foto y lo deja sobre fondo blanco (PNG cuadrado).
//
//   swift sql/catalogo/recortar_productos.swift <carpeta con .jpg> <carpeta de salida> [lado]
//
// Usa el mismo recorte de sujeto que la app Fotos de macOS (Vision,
// VNGenerateForegroundInstanceMaskRequest, macOS 14 o más nuevo). Cada producto se
// recorta a su contorno, se centra en un cuadro blanco de <lado> px (400 de fábrica)
// con un margen y se guarda como <nombre>.png. Si en la foto no encuentra un sujeto,
// lo avisa y no genera nada para ese archivo.

import CoreImage
import Foundation
import ImageIO
import UniformTypeIdentifiers
import Vision

let argumentos = CommandLine.arguments
guard argumentos.count >= 3 else {
    print("Uso: swift recortar_productos.swift <entrada> <salida> [lado]")
    exit(1)
}
let entrada = URL(fileURLWithPath: argumentos[1])
let salida = URL(fileURLWithPath: argumentos[2])
let lado = argumentos.count > 3 ? Int(argumentos[3]) ?? 400 : 400
let ocupa = 0.86   // qué parte del cuadro ocupa el producto (el resto es margen)

let contexto = CIContext()
try FileManager.default.createDirectory(at: salida, withIntermediateDirectories: true)

let archivos = try FileManager.default.contentsOfDirectory(at: entrada, includingPropertiesForKeys: nil)
    .filter { ["jpg", "jpeg", "png", "webp"].contains($0.pathExtension.lowercased()) }
    .sorted { $0.lastPathComponent < $1.lastPathComponent }

/// Caja (en coordenadas de Core Image, origen abajo) de lo que la máscara marca como producto.
func cajaDe(mascara: CIImage, en marco: CGRect) -> CGRect? {
    let ancho = Int(marco.width), alto = Int(marco.height)
    var pixeles = [UInt8](repeating: 0, count: ancho * alto)
    contexto.render(mascara, toBitmap: &pixeles, rowBytes: ancho, bounds: marco,
                    format: .L8, colorSpace: CGColorSpaceCreateDeviceGray())
    var x0 = ancho, x1 = -1, y0 = alto, y1 = -1
    for fila in 0..<alto {
        for columna in 0..<ancho where pixeles[fila * ancho + columna] > 127 {
            if columna < x0 { x0 = columna }
            if columna > x1 { x1 = columna }
            if fila < y0 { y0 = fila }
            if fila > y1 { y1 = fila }
        }
    }
    guard x1 >= 0 else { return nil }
    // render llena el bitmap de arriba abajo: se voltea a coordenadas de Core Image
    return CGRect(x: marco.minX + CGFloat(x0), y: marco.minY + CGFloat(alto - 1 - y1),
                  width: CGFloat(x1 - x0 + 1), height: CGFloat(y1 - y0 + 1))
}

for archivo in archivos {
    let nombre = archivo.deletingPathExtension().lastPathComponent
    guard let foto = CIImage(contentsOf: archivo, options: [.applyOrientationProperty: true]) else {
        print("\(nombre): no se pudo leer")
        continue
    }
    let manejador = VNImageRequestHandler(ciImage: foto)
    let pedido = VNGenerateForegroundInstanceMaskRequest()
    do {
        try manejador.perform([pedido])
        guard let resultado = pedido.results?.first, !resultado.allInstances.isEmpty else {
            print("\(nombre): sin sujeto")
            continue
        }
        let buffer = try resultado.generateScaledMaskForImage(forInstances: resultado.allInstances, from: manejador)
        let mascara = CIImage(cvPixelBuffer: buffer)
            .transformed(by: CGAffineTransform(translationX: foto.extent.minX, y: foto.extent.minY))

        guard let caja = cajaDe(mascara: mascara, en: foto.extent) else {
            print("\(nombre): máscara vacía")
            continue
        }

        // El producto sobre blanco, recortado a su contorno
        let blanco = CIImage(color: .white).cropped(to: foto.extent)
        let mezcla = CIFilter(name: "CIBlendWithMask", parameters: [
            kCIInputImageKey: foto, kCIInputBackgroundImageKey: blanco, kCIInputMaskImageKey: mascara,
        ])!.outputImage!.cropped(to: caja)

        // Centrado en el cuadro, ocupando el 86 % del lado más largo
        let escala = (Double(lado) * ocupa) / Double(max(caja.width, caja.height))
        let chica = mezcla
            .transformed(by: CGAffineTransform(translationX: -caja.minX, y: -caja.minY))
            .applyingFilter("CILanczosScaleTransform", parameters: [kCIInputScaleKey: escala, kCIInputAspectRatioKey: 1.0])
        let dx = (Double(lado) - chica.extent.width) / 2, dy = (Double(lado) - chica.extent.height) / 2
        let cuadro = CGRect(x: 0, y: 0, width: lado, height: lado)
        let final = chica.transformed(by: CGAffineTransform(translationX: dx, y: dy))
            .composited(over: CIImage(color: .white).cropped(to: cuadro))
            .cropped(to: cuadro)

        guard let imagen = contexto.createCGImage(final, from: cuadro, format: .RGBA8, colorSpace: CGColorSpace(name: CGColorSpace.sRGB)) else {
            print("\(nombre): no se pudo generar")
            continue
        }
        let destino = salida.appendingPathComponent("\(nombre).png")
        let escritor = CGImageDestinationCreateWithURL(destino as CFURL, UTType.png.identifier as CFString, 1, nil)!
        CGImageDestinationAddImage(escritor, imagen, nil)
        CGImageDestinationFinalize(escritor)
        print("\(nombre): ok (\(resultado.allInstances.count) sujeto\(resultado.allInstances.count == 1 ? "" : "s"))")
    } catch {
        print("\(nombre): \(error.localizedDescription)")
    }
}
